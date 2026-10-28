import { cp, mkdir, readFile, readdir, writeFile, rm } from 'node:fs/promises';
import { resolve } from 'node:path';
import { execFileSync } from 'node:child_process';

const sha = process.argv[2];
if (!/^[a-f0-9]{40}$/.test(sha || '')) throw new Error('A full commit SHA is required.');
const root = resolve(import.meta.dirname, '..');
const output = resolve(root, 'deploy/artifacts');
const release = resolve(output, sha);
await mkdir(output, { recursive: true });
await mkdir(release); // Never overwrite an already prepared release.
const backend = resolve(release, 'backend');
await mkdir(backend);
for (const name of ['app', 'bootstrap', 'config', 'routes', 'lang', 'public', 'vendor', 'artisan', 'composer.json', 'composer.lock']) {
  const source = name === 'vendor' && process.env.CRM_RUNTIME_VENDOR ? resolve(process.env.CRM_RUNTIME_VENDOR) : resolve(root, 'backend', name);
  await cp(source, resolve(backend, name), { recursive: true });
}
for (const name of await readdir(resolve(backend, 'bootstrap/cache'))) {
  if (name !== '.gitignore') await rm(resolve(backend, 'bootstrap/cache', name));
}
await mkdir(resolve(backend, 'resources'));
await cp(resolve(root, 'backend/resources/views'), resolve(backend, 'resources/views'), { recursive: true });
await mkdir(resolve(backend, 'database'));
for (const name of ['migrations', 'seeders']) {
  await cp(resolve(root, 'backend/database', name), resolve(backend, 'database', name), { recursive: true });
}
await cp(resolve(root, 'frontend/dist/maruderm-crm/browser'), resolve(backend, 'public'), { recursive: true, filter: (source) => !source.endsWith('.map') });
await cp(resolve(root, 'deploy/public/index.php'), resolve(release, 'launcher.php'));
await writeFile(resolve(backend, 'public/release.json'), JSON.stringify({ revision: sha }) + '\n');
await writeFile(resolve(backend, 'public/robots.txt'), 'User-agent: *\nDisallow: /\n');

async function inspect(directory) {
  for (const entry of await readdir(directory, { withFileTypes: true })) {
    if (entry.name === '.env' || entry.name.startsWith('.env.') || /\.(pem|key)$/.test(entry.name)) {
      throw new Error('Secret-bearing file in release payload.');
    }
    const path = resolve(directory, entry.name);
    if (entry.isDirectory()) await inspect(path);
    else if (entry.isSymbolicLink()) throw new Error('Unexpected symlink in release payload.');
    else if (entry.name === 'index.html' && path === resolve(backend, 'public/index.html')) {
      if (!(await readFile(path, 'utf8')).includes('<app-root')) throw new Error('Angular shell is missing.');
    }
  }
}
await inspect(release);
execFileSync('tar', ['-C', release, '-czf', resolve(output, `${sha}.tar.gz`), '.']);
console.log(`Prepared checksummed-release input for ${sha}; only runtime files included.`);
