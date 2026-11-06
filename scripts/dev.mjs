import { spawn } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { resolve } from 'node:path';

const root = fileURLToPath(new URL('../', import.meta.url));
const frontendPort = process.env.CRM_FRONTEND_PORT || '4201';
const backendPort = process.env.CRM_BACKEND_PORT || '8011';

for (const port of [frontendPort, backendPort]) {
  if (!/^\d+$/.test(port) || Number(port) < 1024 || Number(port) > 65535) {
    throw new Error('CRM ports must be integers between 1024 and 65535.');
  }
}
if (frontendPort === backendPort) throw new Error('CRM ports must be different.');

const children = [];
let stopping = false;
function stop(code) {
  if (stopping) return;
  stopping = true;
  process.exitCode = code;
  for (const child of children) child.kill('SIGTERM');
  // Also reap a stalled server when run outside systemd.
  setTimeout(() => {
    for (const child of children) child.kill('SIGKILL');
  }, 5000).unref();
}

function start(command, args, cwd, extraEnv = {}) {
  const child = spawn(command, args, {
    cwd: resolve(root, cwd),
    stdio: 'inherit',
    env: { ...process.env, ...extraEnv },
  });
  children.push(child);
  child.on('error', (error) => {
    console.error(`Could not start ${command}: ${error.message}`);
    stop(1);
  });
  child.on('exit', (code) => { if (!stopping) stop(code || 1); });
}

start('php', ['artisan', 'serve', '--host=127.0.0.1', `--port=${backendPort}`, '--tries=1', '--no-reload'], 'backend');
start('php', ['artisan', 'schedule:work', '--no-interaction'], 'backend');
start(process.execPath, ['../scripts/frontend-dev.mjs', '--host=127.0.0.1', `--port=${frontendPort}`, '--proxy-config=proxy.conf.cjs'], 'frontend', { NG_CLI_ANALYTICS: 'false' });

process.on('SIGINT', () => stop(0));
process.on('SIGTERM', () => stop(0));
