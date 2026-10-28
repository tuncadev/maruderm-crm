export const SUPPORTED_LOCALES = [
  { code: 'uk', label: 'Укр', name: 'Українська' },
  { code: 'ru', label: 'Рус', name: 'Русский' },
  { code: 'en', label: 'Eng', name: 'English' },
  { code: 'tr', label: 'Tür', name: 'Türkçe' },
] as const;

export type Locale = (typeof SUPPORTED_LOCALES)[number]['code'];
