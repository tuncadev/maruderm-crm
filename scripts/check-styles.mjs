import { readdir, readFile } from 'node:fs/promises';
import { relative, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { Script } from 'node:vm';

const frontend = fileURLToPath(new URL('../frontend/', import.meta.url));
const allowed = new Set(['src/styles.css', 'public/assets/ui/tailwind.css']);
const problems = [];
async function inspect(directory) {
  for (const entry of await readdir(directory, { withFileTypes: true })) {
    const path = resolve(directory, entry.name);
    if (entry.isDirectory()) { await inspect(path); continue; }
    const name = relative(frontend, path);
    if (/\.(css|scss|sass|less)$/.test(name) && !allowed.has(name)) problems.push(`${name}: use Tailwind utilities`);
    if (name === 'public/assets/ui/administrator.js') continue;
    if (!/\.(ts|js|html)$/.test(name)) continue;
    const source = await readFile(path, 'utf8');
    if (/\[[^\]\n]*(?:#[\da-f]{3,8}|\d(?:px|rem|em))[^\]\n]*\]/i.test(source)) {
      problems.push(`${name}: use Tailwind's standard colors, spacing and breakpoints`);
    }
    if (name === 'public/prototypes/administrator/index.html' && /src="(?:dashboard|orders|overview|pages)\.js"/.test(source)) {
      problems.push(`${name}: load the compiled Administrator bundle once`);
    }
    if (name.startsWith('public/') && name.endsWith('.js')) {
      try { new Script(source, { filename: name }); }
      catch (error) { problems.push(`${name}: ${error.message}`); }
    }
    if (/\b(?:styleUrls?|styles)\s*:/.test(source) || /<style[\s>]/i.test(source)) problems.push(`${name}: embedded stylesheet`);
    for (const match of source.matchAll(/\bstyle="([^"]*)"/g)) {
      if (match[1].split(';').some(value => value.trim() && !/^\s*--[\w-]+:/.test(value))) problems.push(`${name}: inline presentation; use utilities and runtime CSS variables`);
    }
    if (/\.style\.(?!setProperty|getPropertyValue)[\w-]+\s*=/.test(source)) problems.push(`${name}: runtime presentation; use CSS variables`);
  }
}
await inspect(resolve(frontend, 'src'));
await inspect(resolve(frontend, 'public'));
if (problems.length) {
  console.error(problems.join('\n'));
  process.exitCode = 1;
} else console.log('Tailwind-only styling sources valid.');
