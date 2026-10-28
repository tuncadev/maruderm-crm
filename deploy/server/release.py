#!/usr/bin/env python3
"""Checksummed CRM releases. No database, migration, seeding or WordPress operations."""
import contextlib
import fcntl
import hashlib
import json
import os
from pathlib import Path, PurePosixPath
import re
import shutil
import socket
import subprocess
import sys
import tarfile
import time
import urllib.request


class Release:
    def __init__(self, root, php, origin):
        self.root = Path(root).resolve()
        self.web = self.root / 'www'
        self.state = self.root / 'deploy-state'
        self.releases = self.root / 'releases'
        self.shared = self.root / 'shared'
        self.incoming = self.root / 'deploy-incoming'
        self.php = php
        self.origin = origin.rstrip('/')
        if not self.web.is_dir():
            raise RuntimeError('Configured document root is missing')
        for folder in [self.state, self.releases, self.shared, self.incoming]:
            folder.mkdir(exist_ok=True, mode=0o750)
        self.state.chmod(0o700)
        self.incoming.chmod(0o700)

    @staticmethod
    def target(sha):
        if not re.fullmatch(r'[a-f0-9]{40}', sha):
            raise RuntimeError('Invalid commit SHA')
        return '../releases/{}/backend/public'.format(sha)

    def current(self):
        link = self.web / 'current'
        if link.is_symlink():
            target = os.readlink(str(link))
            if not re.fullmatch(r'\.\./releases/[a-f0-9]{40}/backend/public', target):
                raise RuntimeError('Unexpected live pointer')
            return target
        if link.exists():
            raise RuntimeError('Live pointer is not a symlink')
        return None

    def switch(self, target):
        temporary = self.web / 'current.next'
        if temporary.exists() or temporary.is_symlink():
            raise RuntimeError('An unfinished live-pointer operation exists')
        temporary.symlink_to(target)
        os.replace(str(temporary), str(self.web / 'current'))

    def unpack(self, sha, checksum):
        archive = self.incoming / (sha + '.tar.gz')
        if not re.fullmatch(r'[a-f0-9]{64}', checksum):
            raise RuntimeError('Invalid checksum')
        with archive.open('rb') as source:
            digest = hashlib.sha256()
            for block in iter(lambda: source.read(1024 * 1024), b''):
                digest.update(block)
        if digest.hexdigest() != checksum:
            raise RuntimeError('Archive checksum mismatch')
        destination = self.releases / sha
        if destination.exists():
            marker = json.loads((destination / 'backend/public/release.json').read_text())
            if destination.is_symlink() or marker.get('revision') != sha:
                raise RuntimeError('Existing release cannot be reused')
            return destination
        partial = self.releases / (sha + '.partial')
        if partial.exists():
            raise RuntimeError('An incomplete release must be inspected before retrying')
        partial.mkdir(mode=0o750)
        try:
            with tarfile.open(str(archive), 'r:gz') as bundle:
                for member in bundle.getmembers():
                    path = PurePosixPath(member.name)
                    if path.is_absolute() or '..' in path.parts or not (member.isfile() or member.isdir()):
                        raise RuntimeError('Unsafe archive member')
                    if path.parts and path.parts[0] not in ['backend', 'launcher.php']:
                        raise RuntimeError('Unexpected archive content')
                    if '.env' in path.parts or 'storage' in path.parts[:2]:
                        raise RuntimeError('Mutable or secret data in archive')
                bundle.extractall(str(partial))
            if json.loads((partial / 'backend/public/release.json').read_text()).get('revision') != sha:
                raise RuntimeError('Release marker mismatch')
            os.replace(str(partial), str(destination))
        except Exception:
            # Preserve the partial tree for inspection; never erase unknown server state.
            raise
        return destination

    def prepare(self, release):
        env = self.shared / '.env'
        if not env.is_file() or env.stat().st_mode & 0o077:
            raise RuntimeError('Production shared/.env is missing or not private')
        backend = release / 'backend'
        for name, target in [('.env', env), ('storage', self.shared / 'storage')]:
            link = backend / name
            if link.is_symlink() and os.readlink(str(link)) != str(target):
                raise RuntimeError('Unexpected mutable-data symlink')
            if not link.is_symlink():
                if link.exists():
                    raise RuntimeError('Release contains mutable runtime data')
                link.symlink_to(target)
        for folder in ['app/private', 'app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs']:
            (self.shared / 'storage' / folder).mkdir(parents=True, exist_ok=True, mode=0o750)
        (backend / 'bootstrap/cache').mkdir(parents=True, exist_ok=True, mode=0o750)
        log = self.state / (release.name + '.prepare.log')
        with log.open('w') as output:
            log.chmod(0o600)
            for command in ['package:discover', 'config:cache']:
                result = subprocess.call([self.php, 'artisan', command, '--quiet', '--no-interaction'], cwd=str(backend), stdout=output, stderr=output)
                if result:
                    raise RuntimeError('PHP release preparation failed; inspect the private prepare log')
        for file in (backend / 'bootstrap/cache').glob('*.php'):
            file.chmod(0o600)

    @staticmethod
    def check_http(origin, sha):
        for path in ['/api/v1/health', '/login', '/release.json']:
            with urllib.request.urlopen(origin + path, timeout=10) as response:
                body = response.read()
                if response.status != 200:
                    raise RuntimeError('HTTP health check failed')
            if path == '/api/v1/health' and json.loads(body) != {'status': 'ok', 'service': 'maruderm-crm'}:
                raise RuntimeError('API health contract failed')
            if path == '/login':
                text = body.decode('utf-8')
                if '<app-root' not in text:
                    raise RuntimeError('Angular shell is missing')
                scripts = re.findall(r'<script[^>]+src="([^"]+)"', text)
                if not scripts:
                    raise RuntimeError('Angular scripts are missing')
                with urllib.request.urlopen(origin + '/' + scripts[-1].lstrip('/'), timeout=10) as asset:
                    if asset.status != 200 or 'javascript' not in asset.headers.get('Content-Type', ''):
                        raise RuntimeError('Angular asset check failed')
            if path == '/release.json' and json.loads(body).get('revision') != sha:
                raise RuntimeError('Public revision mismatch')

    def smoke(self, release):
        with contextlib.closing(socket.socket()) as probe:
            probe.bind(('127.0.0.1', 0))
            port = probe.getsockname()[1]
        public = release / 'backend/public'
        router = release / 'backend/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'
        log = self.state / (release.name + '.smoke.log')
        with log.open('w') as output:
            log.chmod(0o600)
            server = subprocess.Popen([self.php, '-S', '127.0.0.1:' + str(port), '-t', str(public), str(router)], cwd=str(public), stdout=output, stderr=output)
            try:
                for _ in range(40):
                    if server.poll() is not None:
                        raise RuntimeError('Private smoke server failed to start')
                    try:
                        self.check_http('http://127.0.0.1:' + str(port), release.name)
                        return
                    except Exception:
                        time.sleep(0.2)
                raise RuntimeError('Private release smoke check failed')
            finally:
                server.terminate()
                try:
                    server.wait(timeout=5)
                except subprocess.TimeoutExpired:
                    server.kill()
                    server.wait()

    def install_public_files(self, release):
        launcher = self.web / 'index.php'
        source = release / 'launcher.php'
        if launcher.exists() and launcher.read_bytes() != source.read_bytes():
            raise RuntimeError('Existing public launcher differs; manual review required')
        if not launcher.exists():
            shutil.copyfile(str(source), str(launcher))
            launcher.chmod(0o640)
        public = release / 'backend/public'
        for source in public.iterdir():
            name = source.name
            if name.startswith('.') or name == 'index.php':
                continue
            destination = self.web / name
            if source.is_file() and re.search(r'-[A-Z0-9]{8,}\.(js|css)$', name):
                if destination.exists() and destination.read_bytes() != source.read_bytes():
                    raise RuntimeError('Content-addressed asset collision')
                if not destination.exists():
                    shutil.copyfile(str(source), str(destination))
                    destination.chmod(0o640)
                continue
            expected = 'current/' + name
            if destination.is_symlink():
                if os.readlink(str(destination)) != expected:
                    raise RuntimeError('Unexpected public asset symlink')
                continue
            if destination.exists():
                if name != 'index.html' or not destination.is_file():
                    raise RuntimeError('Existing public file requires review')
                backup = self.state / 'original-index.html'
                if not backup.exists():
                    shutil.copyfile(str(destination), str(backup))
                    backup.chmod(0o600)
                destination.unlink()
            destination.symlink_to(expected)

    def preflight_public_files(self, release):
        launcher = self.web / 'index.php'
        if launcher.is_symlink() or (launcher.exists() and launcher.read_bytes() != (release / 'launcher.php').read_bytes()):
            raise RuntimeError('Existing public launcher requires review')
        for source in (release / 'backend/public').iterdir():
            name = source.name
            if name.startswith('.') or name == 'index.php':
                continue
            destination = self.web / name
            if destination.is_symlink():
                if os.readlink(str(destination)) != 'current/' + name:
                    raise RuntimeError('Unexpected public asset symlink')
            elif destination.exists():
                hashed = source.is_file() and re.search(r'-[A-Z0-9]{8,}\.(js|css)$', name)
                if hashed:
                    if destination.read_bytes() != source.read_bytes():
                        raise RuntimeError('Content-addressed asset collision')
                elif name != 'index.html' or not destination.is_file():
                    raise RuntimeError('Existing public file requires review')

    def restore(self, target):
        if target:
            self.switch(target)
        else:
            current = self.web / 'current'
            if current.is_symlink():
                current.unlink()
            launcher = self.web / 'index.php'
            if launcher.is_file():
                launcher.unlink()
            original = self.state / 'original-index.html'
            index = self.web / 'index.html'
            if original.is_file():
                if index.is_symlink():
                    index.unlink()
                shutil.copyfile(str(original), str(index))
                index.chmod(0o640)

    def activate(self, sha, checksum):
        target = self.target(sha)
        release = self.unpack(sha, checksum)
        previous = self.current()
        if previous == target:
            self.check_http(self.origin, sha)
            return
        self.prepare(release)
        self.smoke(release)
        self.preflight_public_files(release)
        previous_file = self.state / (sha + '.previous')
        previous_file.write_text(previous or '')
        previous_file.chmod(0o600)
        try:
            self.install_public_files(release)
            self.switch(target)
            for attempt in range(6):
                try:
                    self.check_http(self.origin, sha)
                    break
                except Exception:
                    if attempt == 5:
                        raise
                    time.sleep(2)
        except Exception:
            self.restore(previous)
            raise RuntimeError('Release activation failed; previous live state restored')
        if self.current() != target:
            raise RuntimeError('Live pointer verification failed')
        self.prune(previous)
        (self.incoming / (sha + '.tar.gz')).unlink()

    def prune(self, previous):
        protected = {self.current(), previous}
        folders = sorted([p for p in self.releases.iterdir() if p.is_dir() and not p.is_symlink() and re.fullmatch(r'[a-f0-9]{40}', p.name)], key=lambda p: p.stat().st_mtime, reverse=True)
        keep = {p for p in folders if self.target(p.name) in protected}
        for folder in folders:
            if len(keep) >= 3:
                break
            keep.add(folder)
        for folder in folders:
            if folder not in keep and folder.parent.resolve() == self.releases.resolve():
                shutil.rmtree(str(folder))


def main():
    if len(sys.argv) not in [3, 4] or sys.argv[1] not in ['activate', 'rollback']:
        raise RuntimeError('Usage: release.py activate SHA CHECKSUM | rollback SHA')
    action, sha = sys.argv[1:3]
    Release.target(sha)
    os.umask(0o027)
    manager = Release(os.environ.get('CRM_APP_ROOT', '/home/citymody/crm.maruderm.com.ua'), os.environ.get('CRM_PHP', '/usr/local/php84/bin/php'), os.environ.get('CRM_ORIGIN', 'https://crm.maruderm.com.ua'))
    with (manager.state / 'release.lock').open('w') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX)
        if action == 'activate' and len(sys.argv) == 4:
            manager.activate(sha, sys.argv[3])
        elif action == 'rollback':
            if manager.current() != manager.target(sha):
                raise RuntimeError('Rollback refused: supplied release is not live')
            manager.restore((manager.state / (sha + '.previous')).read_text() or None)
        else:
            raise RuntimeError('Checksum required')
    print('CRM {} completed for {}.'.format(action, sha))


if __name__ == '__main__':
    try:
        main()
    except Exception as error:
        print('CRM release failed: {}.'.format(str(error) if isinstance(error, RuntimeError) else type(error).__name__), file=sys.stderr)
        sys.exit(1)
