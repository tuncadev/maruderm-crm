# Translation guide

Translators edit UTF-8 JSON files in `locales/`. No Angular or TypeScript edits are needed for wording corrections.

```text
locales/
  en/                 English source text and reference keys
    auth.json         Login screen, form labels and preview messages
    common.json       Shared labels and environment status messages
  uk/                 Ukrainian; default interface language
    auth.json
    common.json
  ru/                 Russian
    auth.json
    common.json
  tr/                 Turkish
    auth.json
    common.json
```

## Make a correction

1. Open the file for your language and screen. Use `common.json` for shared wording.
2. Edit the **text on the right** of a key. Keep the key on the left unchanged.
3. Keep variables such as `{site}` exactly as written. You may move them to a natural position in the sentence. The application supplies the store name.
4. Save as UTF-8. JSON uses double quotes and does not allow comments or trailing commas. Escape double quotes inside text with `\"`. Ordinary apostrophes and Turkish/Ukrainian/Russian characters need no escaping. Do not add HTML.
5. From the project root, run `npm run check:i18n`. Review the changed language on the relevant screen, including mobile.

Example Turkish entry:

```json
{
  "introduction": "{site} çalışma alanınıza giriş yapın."
}
```

Wording changes appear through local development reload. Production wording changes require a reviewed application build and deployment; these files are not edited through WordPress or a CRM database.

## Rules for developers

- English is the reference key structure, while Ukrainian is the default display language.
- Keep the same namespace files, keys and placeholder names in all four languages. Do not silently fill missing translations with another language.
- Keep shared phrases in `common.json` and screen-specific phrases in a feature namespace, such as `auth.json`. Introduce a namespace when its feature is implemented.
- Each locale folder is independent so a translator can work on one language without touching the others.
- `catalog.ts` imports the JSON files and checks their shape against the English structure at compile time. Components read namespaces from the catalog; do not place interface translations in component TypeScript or templates.
- `frontend/src/app/core/locales.ts` registers supported languages, their native names and switcher labels. Adding a language requires its registry entry, namespace files and catalog imports.
- `npm run check:i18n` validates JSON, matching namespace files and nested keys, non-empty string values, and placeholder parity. The frontend production build runs this automatically before compiling.
- `npm run test:i18n` tests the validator against missing keys, spelling mistakes, invalid values and broken variables.

The current messages use simple named variables such as `{site}`. Plural-sensitive messages, dates, numbers and currencies should use locale-aware formatting when those features are introduced; do not build them by joining translated sentence fragments.
