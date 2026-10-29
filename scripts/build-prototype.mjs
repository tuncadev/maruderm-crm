import { readFile, writeFile, watch } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';

const require = createRequire(new URL('../frontend/package.json', import.meta.url));
const { transform } = require('esbuild');
const directory = new URL('../frontend/public/prototypes/administrator/', import.meta.url);
const sources = ['dashboard.js', 'orders.js', 'overview.js', 'pages.js'];
const output = new URL('../frontend/public/assets/ui/administrator.js', import.meta.url);
const badgeStyles = new URL('../frontend/src/app/shared/role-badge-styles.json', import.meta.url);
const tableStyles = new URL('../frontend/src/app/shared/table-styles.json', import.meta.url);

async function build() {
  const scripts = await Promise.all(sources.map(name => readFile(new URL(name, directory), 'utf8')));
  const badges = JSON.parse(await readFile(badgeStyles, 'utf8'));
  const tables = JSON.parse(await readFile(tableStyles, 'utf8'));
  const sharedTables = `const sharedTableClasses = ${JSON.stringify(tables.classes)};`;
  const sharedBadges = `const roleBadgeStyles = ${JSON.stringify(badges)};
    const roleVariant = role =>
      roleBadgeStyles.roles[Object.hasOwn(roleBadgeStyles.roles, role) ? role : 'viewer'];
    const roleBadgeClasses = role => roleBadgeStyles.base + ' ' +
      roleVariant(role);
    const roleTextClasses = role => roleVariant(role).split(' ')
      .filter(value => value.startsWith('text-') || value.startsWith('dark:text-')).join(' ');`;
  // These scripts intentionally share lexical state. Concatenate before bundling
  // so the prototype keeps the same initialization and authenticated API behavior.
  const result = await transform(`'use strict';\n${sharedBadges}\n${sharedTables}\n${scripts.join('\n;\n')}`, {
    format: 'iife', target: 'es2022', minify: true, legalComments: 'none',
    sourcefile: 'administrator.js',
  });
  await writeFile(output, result.code);
  console.log('Administrator scripts bundled.');
}

if (!process.argv.includes('--watch-only')) await build();
if (process.argv.includes('--watch-only')) {
  async function watchInputs(folder, names) {
    for await (const event of watch(fileURLToPath(folder))) {
      if (names.includes(event.filename)) await build();
    }
  }
  await Promise.all([
    watchInputs(directory, sources),
    watchInputs(new URL('./', badgeStyles), ['role-badge-styles.json', 'table-styles.json']),
  ]);
}
