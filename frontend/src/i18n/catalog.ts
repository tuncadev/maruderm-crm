import type { Locale } from '../app/core/locales';
import enAuth from './locales/en/auth.json';
import enCommon from './locales/en/common.json';
import ukAuth from './locales/uk/auth.json';
import ukCommon from './locales/uk/common.json';
import ruAuth from './locales/ru/auth.json';
import ruCommon from './locales/ru/common.json';
import trAuth from './locales/tr/auth.json';
import trCommon from './locales/tr/common.json';

import enRoot from './locales/en/root.json';
import ukRoot from './locales/uk/root.json';
import ruRoot from './locales/ru/root.json';
import trRoot from './locales/tr/root.json';

// English defines the key structure; Ukrainian remains the default UI language.
export type Messages = {
  root: typeof enRoot;
  auth: typeof enAuth;
  common: typeof enCommon;
};

export const TRANSLATIONS = {
  uk: { root: ukRoot, auth: ukAuth, common: ukCommon },
  ru: { root: ruRoot, auth: ruAuth, common: ruCommon },
  en: { root: enRoot, auth: enAuth, common: enCommon },
  tr: { root: trRoot, auth: trAuth, common: trCommon },
} satisfies Record<Locale, Messages>;
