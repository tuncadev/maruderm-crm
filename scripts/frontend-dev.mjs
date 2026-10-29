import { spawn, spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const frontend = fileURLToPath(new URL('../frontend/', import.meta.url));
const tailwind = ['node_modules/@tailwindcss/cli/dist/index.mjs', '-i', 'src/styles.css', '-o', 'public/assets/ui/tailwind.css'];
const initial = spawnSync(process.execPath, tailwind, { cwd: frontend, stdio: 'inherit' });
if (initial.status !== 0) process.exit(initial.status || 1);
const mail = spawnSync(process.execPath, ['../scripts/build-mail.mjs'], { cwd: frontend, stdio: 'inherit' });
if (mail.status !== 0) process.exit(mail.status || 1);
const prototype = spawnSync(process.execPath, ['../scripts/build-prototype.mjs'], { cwd: frontend, stdio: 'inherit' });
if (prototype.status !== 0) process.exit(prototype.status || 1);

const children = [
  spawn(process.execPath, [...tailwind, '--watch=always'], { cwd: frontend, stdio: 'inherit' }),
  spawn(process.execPath, ['node_modules/@angular/cli/bin/ng.js', 'serve', ...process.argv.slice(2)], { cwd: frontend, stdio: 'inherit' }),
  spawn(process.execPath, ['../scripts/build-mail.mjs', '--watch-only'], { cwd: frontend, stdio: 'inherit' }),
  spawn(process.execPath, ['../scripts/build-prototype.mjs', '--watch-only'], { cwd: frontend, stdio: 'inherit' }),
];
let stopping = false;
function stop(code) {
  if (stopping) return;
  stopping = true;
  process.exitCode = code;
  for (const child of children) child.kill('SIGTERM');
  setTimeout(() => { for (const child of children) child.kill('SIGKILL'); }, 5000).unref();
}
for (const child of children) {
  child.on('error', () => { console.error('CRM frontend process could not start.'); stop(1); });
  child.on('exit', code => { if (!stopping) stop(code || 1); });
}
process.on('SIGINT', () => stop(0));
process.on('SIGTERM', () => stop(0));
