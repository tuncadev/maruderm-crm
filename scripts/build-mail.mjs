import { readFile, writeFile, watch } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';

const require = createRequire(new URL('../frontend/package.json', import.meta.url));
const { compile } = require('@tailwindcss/node');
const postcss = require('postcss');
const source = new URL('../backend/resources/views/mail/password-setup.blade.php', import.meta.url);
const output = new URL('../backend/resources/views/mail/password-setup-tailwind.blade.php', import.meta.url);

async function build() {
  const template = await readFile(source, 'utf8');
  const candidates = [...new Set([...template.matchAll(/class="([^"]+)"/g)].flatMap(match => match[1].split(/\s+/)))];
  const compiler = await compile('@import "tailwindcss/utilities.css";', {
    base: fileURLToPath(new URL('../frontend/', import.meta.url)),
    onDependency() {},
  });
  const declarations = new Map();
  postcss.parse(compiler.build(candidates)).walkRules(rule => {
    if (!rule.selector.startsWith('.')) return;
    const candidate = rule.selector.slice(1).replace(/\\([0-9a-f]{1,6})\s?|\\(.)/gi,
      (_, hex, character) => hex ? String.fromCodePoint(parseInt(hex, 16)) : character);
    const values = rule.nodes.filter(node => node.type === 'decl').map(node => `${node.prop}:${node.value}`).join(';');
    if (values) declarations.set(candidate, values);
  });
  for (const candidate of candidates) {
    if (!declarations.has(candidate)) throw new Error(`Email utility could not be compiled: ${candidate}`);
  }
  const html = template.replace(/class="([^"]+)"/g, (_, classes) =>
    `style="${classes.split(/\s+/).map(candidate => declarations.get(candidate)).join(';')}"`);
  // Email clients need inline declarations. Only generated output contains them;
  // the authored Blade template uses Tailwind and keeps all escaped data bindings.
  await writeFile(output, `{{-- Generated from password-setup.blade.php by npm run build:styles. --}}\n${html}`);
  console.log('Password email compiled from Tailwind utilities.');
}

if (!process.argv.includes('--watch-only')) await build();
if (process.argv.includes('--watch-only')) {
  for await (const event of watch(new URL('./', source))) {
    if (event.filename === 'password-setup.blade.php') await build();
  }
}
