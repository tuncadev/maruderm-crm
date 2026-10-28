import type { Locale } from '../app/core/locales';
import enAuth from './locales/en/auth.json';
import enCommon from './locales/en/common.json';
import ukAuth from './locales/uk/auth.json';
import ukCommon from './locales/uk/common.json';
import ruAuth from './locales/ru/auth.json';
import ruCommon from './locales/ru/common.json';
import trAuth from './locales/tr/auth.json';
import trCommon from './locales/tr/common.json';

// English defines the key structure; Ukrainian remains the default UI language.
export type Messages = {
  auth: typeof enAuth;
  common: typeof enCommon;
};

export const TRANSLATIONS = {
  uk: { auth: ukAuth, common: ukCommon },
  ru: { auth: ruAuth, common: ruCommon },
  en: { auth: enAuth, common: enCommon },
  tr: { auth: trAuth, common: trCommon },
} satisfies Record<Locale, Messages>;
