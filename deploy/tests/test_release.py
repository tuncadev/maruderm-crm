import hashlib
import importlib.util
import io
import json
from pathlib import Path
import tarfile
import tempfile
import unittest
from unittest import mock

spec = importlib.util.spec_from_file_location('crm_release', str(Path(__file__).parents[1] / 'server/release.py'))
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


class ReleaseTests(unittest.TestCase):
    def setUp(self):
        self.temporary = tempfile.TemporaryDirectory()
        self.root = Path(self.temporary.name)
        (self.root / 'www').mkdir()
        (self.root / 'www/index.html').write_text('hosting placeholder')
        self.manager = module.Release(self.root, 'php', 'https://crm.example.test')
        self.manager.prepare = mock.Mock()
        self.manager.smoke = mock.Mock()
        self.manager.check_http = mock.Mock()

    def tearDown(self):
        self.temporary.cleanup()

    def archive(self, character, extra=None):
        sha = character * 40
        archive = self.manager.incoming / (sha + '.tar.gz')
        files = {
            'backend/public/index.html': b'<app-root></app-root>',
            'backend/public/main-AAAAAAAA.js': b'console.log("runtime");',
            'backend/public/release.json': json.dumps({'revision': sha}).encode(),
            'launcher.php': b'<?php /* stable launcher */',
        }
        files.update(extra or {})
        with tarfile.open(str(archive), 'w:gz') as output:
            for name, body in files.items():
                entry = tarfile.TarInfo(name)
                entry.size = len(body)
                output.addfile(entry, io.BytesIO(body))
        return sha, hashlib.sha256(archive.read_bytes()).hexdigest()

    def test_success_switches_only_public_pointer_and_keeps_previous(self):
        first, checksum = self.archive('a')
        self.manager.activate(first, checksum)
        self.assertEqual(self.manager.current(), self.manager.target(first))
        self.assertEqual((self.root / 'www/current').resolve(), self.root / 'releases' / first / 'backend/public')
        self.assertEqual((self.root / 'www/index.html').read_text(), '<app-root></app-root>')
        second, checksum = self.archive('b')
        self.manager.activate(second, checksum)
        self.assertEqual((self.manager.state / (second + '.previous')).read_text(), self.manager.target(first))
        self.assertTrue((self.manager.releases / first).is_dir())

    def test_invalid_checksum_does_not_change_existing_site(self):
        sha, _ = self.archive('a')
        with self.assertRaisesRegex(RuntimeError, 'checksum mismatch'):
            self.manager.activate(sha, '0' * 64)
        self.assertIsNone(self.manager.current())
        self.assertEqual((self.root / 'www/index.html').read_text(), 'hosting placeholder')

    def test_failed_pre_switch_smoke_preserves_existing_live_pointer(self):
        sha, checksum = self.archive('a')
        self.manager.activate(sha, checksum)
        next_sha, checksum = self.archive('b')
        self.manager.smoke.side_effect = RuntimeError('smoke failed')
        with self.assertRaisesRegex(RuntimeError, 'smoke failed'):
            self.manager.activate(next_sha, checksum)
        self.assertEqual(self.manager.current(), self.manager.target(sha))

    def test_failed_public_health_rolls_back(self):
        first, checksum = self.archive('a')
        self.manager.activate(first, checksum)
        second, checksum = self.archive('b')
        self.manager.check_http.side_effect = RuntimeError('public health failed')
        with mock.patch.object(module.time, 'sleep'), self.assertRaisesRegex(RuntimeError, 'previous live state restored'):
            self.manager.activate(second, checksum)
        self.assertEqual(self.manager.current(), self.manager.target(first))

    def test_first_failed_activation_restores_placeholder(self):
        sha, checksum = self.archive('a')
        self.manager.check_http.side_effect = RuntimeError('public health failed')
        with mock.patch.object(module.time, 'sleep'), self.assertRaises(RuntimeError):
            self.manager.activate(sha, checksum)
        self.assertIsNone(self.manager.current())
        self.assertEqual((self.root / 'www/index.html').read_text(), 'hosting placeholder')
        self.assertFalse((self.root / 'www/index.php').exists())

    def test_existing_foreign_launcher_is_never_overwritten_or_removed(self):
        (self.root / 'www/index.php').write_text('unrelated existing code')
        sha, checksum = self.archive('a')
        with self.assertRaisesRegex(RuntimeError, 'requires review'):
            self.manager.activate(sha, checksum)
        self.assertEqual((self.root / 'www/index.php').read_text(), 'unrelated existing code')

    def test_archive_traversal_and_private_data_are_rejected(self):
        for character, name in [('a', '../outside.txt'), ('b', 'backend/.env')]:
            sha, checksum = self.archive(character, {name: b'not allowed'})
            with self.assertRaises(RuntimeError):
                self.manager.activate(sha, checksum)
            self.assertFalse((self.root / 'outside.txt').exists())

    def test_pruning_keeps_three_releases_and_current_previous(self):
        for character in ['a', 'b', 'c', 'd']:
            sha, checksum = self.archive(character)
            self.manager.activate(sha, checksum)
        folders = [p.name for p in self.manager.releases.iterdir() if p.is_dir() and len(p.name) == 40]
        self.assertEqual(len(folders), 3)
        self.assertIn('d' * 40, folders)
        self.assertIn('c' * 40, folders)
