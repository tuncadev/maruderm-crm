import { readFile, writeFile, watch } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';

const require = createRequire(new URL('../frontend/package.json', import.meta.url));
const { compile } = require('@tailwindcss/node');
const { transform } = require('lightningcss');
const postcss = require('postcss');
const source = new URL('../backend/resources/views/mail/password-setup.blade.php', import.meta.url);
const output = new URL('../backend/resources/views/mail/password-setup-tailwind.blade.php', import.meta.url);

function resolveVariables(value, variables, depth = 0) {
  if (depth > 20) throw new Error('Circular email theme token.');
  while (value.includes('var(')) {
    const start = value.indexOf('var(');
    let nesting = 1, end = start + 4, comma = -1;
    for (; end < value.length && nesting; end++) {
      if (value[end] === '(') nesting++;
      if (value[end] === ')') nesting--;
      if (value[end] === ',' && nesting === 1 && comma === -1) comma = end;
    }
    if (nesting) throw new Error('Invalid email theme value.');
    const name = value.slice(start + 4, comma === -1 ? end - 1 : comma).trim();
    const fallback = comma === -1 ? undefined : value.slice(comma + 1, end - 1).trim();
    const replacement = variables.has(name) ? variables.get(name) : fallback;
    if (replacement === undefined) throw new Error(`Unresolved email theme token: ${name}`);
    value = value.slice(0, start) + resolveVariables(replacement, variables, depth + 1) + value.slice(end);
  }
  return value;
}

async function build() {
  const template = await readFile(source, 'utf8');
  const candidates = [...new Set([...template.matchAll(/class="([^"]+)"/g)].flatMap(match => match[1].split(/\s+/)))];
  const compiler = await compile('@import "tailwindcss";', {
    base: fileURLToPath(new URL('../frontend/', import.meta.url)), onDependency() {},
  });
  const css = postcss.parse(compiler.build(candidates));
  const defaults = new Map();
  css.walkDecls(declaration => {
    if (declaration.prop.startsWith('--') && declaration.parent.type === 'rule' && /:root|:host/.test(declaration.parent.selector)) {
      defaults.set(declaration.prop, declaration.value);
    }
  });
  css.walkAtRules('property', rule => {
    const initial = rule.nodes.find(node => node.type === 'decl' && node.prop === 'initial-value');
    if (initial) defaults.set(rule.params, initial.value);
  });
  const utilities = new Map();
  css.walkRules(rule => {
    if (!rule.selector.startsWith('.')) return;
    const candidate = rule.selector.slice(1).replace(/\\([0-9a-f]{1,6})\s?|\\(.)/gi,
      (_, hex, character) => hex ? String.fromCodePoint(parseInt(hex, 16)) : character);
    if (candidates.includes(candidate)) utilities.set(candidate, rule.nodes.filter(node => node.type === 'decl'));
  });
  for (const candidate of candidates) if (!utilities.has(candidate)) throw new Error(`Email utility could not be compiled: ${candidate}`);

  const html = template.replace(/class="([^"]+)"/g, (_, classes) => {
    const declarations = classes.split(/\s+/).flatMap(candidate => utilities.get(candidate));
    const variables = new Map(defaults);
    for (const declaration of declarations) if (declaration.prop.startsWith('--')) variables.set(declaration.prop, declaration.value);
    const inline = declarations.filter(declaration => !declaration.prop.startsWith('--')).flatMap(declaration => {
      const sides = { 'padding-inline': ['padding-left', 'padding-right'], 'padding-block': ['padding-top', 'padding-bottom'],
        'margin-inline': ['margin-left', 'margin-right'], 'margin-block': ['margin-top', 'margin-bottom'] };
      return (sides[declaration.prop] || [declaration.prop]).map(prop => `${prop}:${resolveVariables(declaration.value, variables)}`);
    }).join(';');
    // Resolve Tailwind's theme variables and modern color values for email clients.
    const compatible = transform({ filename: 'email.css', code: Buffer.from(`.email{${inline}}`),
      targets: { chrome: 80 << 16, safari: 13 << 16 }, minify: true }).code.toString();
    const rule = postcss.parse(compatible).first;
    const style = rule.nodes.map(declaration => `${declaration.prop}:${declaration.value}`).join(';');
    return `style="${style.replaceAll('&', '&amp;').replaceAll('"', '&quot;')}"`;
  });
  await writeFile(output, `{{-- Generated from the Tailwind template by npm run build:styles. --}}\n${html}`);
  console.log('Password email compiled from Tailwind defaults.');
}

if (!process.argv.includes('--watch-only')) await build();
if (process.argv.includes('--watch-only')) {
  for await (const event of watch(new URL('./', source))) if (event.filename === 'password-setup.blade.php') await build();
}
