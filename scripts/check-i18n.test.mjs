import { test } from 'node:test';
import assert from 'node:assert/strict';
import { validateMessages } from './check-i18n.mjs';

test('accepts translated text with reordered placeholders and Unicode', () => {
  assert.deepEqual(validateMessages({ message: 'Hello {name}, welcome to {site}.' }, {
    message: '{site} çalışma alanına hoş geldiniz, {name}.',
  }), []);
});

test('rejects missing and misspelled nested keys', () => {
  const errors = validateMessages({ status: { ready: 'Ready' } }, { status: { raedy: 'Hazır' } });
  assert(errors.some((error) => error.includes('status.ready: missing key')));
  assert(errors.some((error) => error.includes('status.raedy: unexpected key')));
});

test('rejects removed, renamed and unexpected placeholders', () => {
  for (const message of ['Merhaba', 'Merhaba {store}', 'Merhaba {site} {extra}']) {
    assert.equal(validateMessages({ message: 'Hello {site}' }, { message }).length, 1);
  }
});

test('rejects empty values and invalid value types', () => {
  for (const message of ['', '  ', 1, null, ['Hello']]) {
    assert.equal(validateMessages({ message: 'Hello' }, { message }).length, 1);
  }
});

test('rejects arrays in place of namespace objects', () => {
  assert.equal(validateMessages({ title: 'Title' }, []).length, 1);
});
