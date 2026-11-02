import { readFile, readdir } from 'node:fs/promises';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { resolve } from 'node:path';
import { SUPPORTED_LOCALES } from '../frontend/src/app/core/locales.ts';

const object = (value) => value !== null && typeof value === 'object' && !Array.isArray(value);
const placeholders = (text) => [...new Set([...text.matchAll(/\{([a-zA-Z_]\w*)\}/g)].map((match) => match[1]))].sort();

export function validateMessages(reference, translated, location = 'messages') {
  const errors = [];
  if (typeof reference === 'string') {
    if (typeof translated !== 'string' || translated.trim() === '') {
      errors.push(`${location}: translation must be a non-empty string`);
    } else if (JSON.stringify(placeholders(reference)) !== JSON.stringify(placeholders(translated))) {
      errors.push(`${location}: placeholders must match the English source (${placeholders(reference).join(', ') || 'none'})`);
    }
    return errors;
  }
  if (!object(reference) || !object(translated)) {
    return [`${location}: expected an object containing translation strings`];
  }
  for (const key of Object.keys(reference)) {
    if (!Object.hasOwn(translated, key)) {
      errors.push(`${location}.${key}: missing key`);
    } else {
      errors.push(...validateMessages(reference[key], translated[key], `${location}.${key}`));
    }
  }
  for (const key of Object.keys(translated)) {
    if (!Object.hasOwn(reference, key)) errors.push(`${location}.${key}: unexpected key`);
  }
  return errors;
}

async function checkCatalogs() {
  const directory = new URL('../frontend/src/i18n/locales/', import.meta.url);
  const codes = SUPPORTED_LOCALES.map((locale) => locale.code);
  const errors = [];
  const namespaces = (await readdir(new URL('en/', directory))).filter((name) => name.endsWith('.json')).sort();
  if (!namespaces.length) errors.push('English source must contain at least one namespace JSON file');
  for (const entry of await readdir(directory, { withFileTypes: true })) {
    if (entry.isDirectory() && !codes.includes(entry.name)) errors.push(`${entry.name}: locale is not registered`);
  }

  const read = async (locale, namespace) => {
    try {
      return JSON.parse(await readFile(new URL(`${locale}/${namespace}`, directory), 'utf8'));
    } catch {
      errors.push(`${locale}/${namespace}: file is missing or contains invalid JSON`);
      return undefined;
    }
  };

  for (const code of codes) {
    try {
      const files = (await readdir(new URL(`${code}/`, directory))).filter((name) => name.endsWith('.json'));
      for (const file of files) {
        if (!namespaces.includes(file)) errors.push(`${code}/${file}: namespace is not in the English source`);
      }
    } catch {
      errors.push(`${code}: locale directory is missing`);
    }
  }

  for (const namespace of namespaces) {
    const reference = await read('en', namespace);
    if (reference === undefined) continue;
    for (const code of codes) {
      const translation = code === 'en' ? reference : await read(code, namespace);
      if (translation !== undefined) errors.push(...validateMessages(reference, translation, `${code}/${namespace}`));
    }
  }
  // Status aliases must resolve to a translated canonical key, never to upstream display text.
  const statusLabels = await read('en', 'statuses.json');
  try {
    const mappings = JSON.parse(await readFile(new URL('../frontend/src/app/shared/status-mappings.json', import.meta.url), 'utf8'));
    for (const [domain, aliases] of Object.entries(mappings)) {
      for (const [source, target] of Object.entries(aliases)) {
        if (typeof statusLabels?.[domain]?.[target] !== 'string') errors.push(`status-mappings.${domain}.${source}: missing canonical translation ${target}`);
      }
    }
  } catch {
    errors.push('Status mapping registry is missing or invalid JSON');
  }
  if (errors.length) {
    console.error(`Translation validation failed:\n${errors.map((error) => `- ${error}`).join('\n')}`);
    process.exitCode = 1;
  } else {
    console.log(`Translations valid: ${codes.join(', ')}; namespaces: ${namespaces.map((name) => name.replace('.json', '')).join(', ')}.`);
  }
}

if (process.argv[1] && import.meta.url === pathToFileURL(resolve(process.argv[1])).href) {
  checkCatalogs().catch(() => {
    console.error(`Could not read translation catalogs at ${fileURLToPath(new URL('../frontend/src/i18n/locales/', import.meta.url))}.`);
    process.exitCode = 1;
  });
}
