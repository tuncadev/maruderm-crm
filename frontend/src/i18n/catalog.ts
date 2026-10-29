import enAdministrator from './locales/en/administrator.json';
import ukAdministrator from './locales/uk/administrator.json';
import ruAdministrator from './locales/ru/administrator.json';
import trAdministrator from './locales/tr/administrator.json';
import enAtelier from './locales/en/atelier.json';
import ukAtelier from './locales/uk/atelier.json';
import ruAtelier from './locales/ru/atelier.json';
import trAtelier from './locales/tr/atelier.json';
import enMarketplace from './locales/en/marketplace.json';
import ukMarketplace from './locales/uk/marketplace.json';
import ruMarketplace from './locales/ru/marketplace.json';
import trMarketplace from './locales/tr/marketplace.json';
import enAi from './locales/en/ai.json';
import ukAi from './locales/uk/ai.json';
import ruAi from './locales/ru/ai.json';
import trAi from './locales/tr/ai.json';
import trPassword from './locales/tr/password.json';
import ruPassword from './locales/ru/password.json';
import ukPassword from './locales/uk/password.json';
import enPassword from './locales/en/password.json';
import enUsers from './locales/en/users.json';
import ukUsers from './locales/uk/users.json';
import ruUsers from './locales/ru/users.json';
import trUsers from './locales/tr/users.json';
import enStore from './locales/en/store.json';
import ukStore from './locales/uk/store.json';
import ruStore from './locales/ru/store.json';
import trStore from './locales/tr/store.json';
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
  administrator: typeof enAdministrator;
  atelier: typeof enAtelier;
  marketplace: typeof enMarketplace;
  ai: typeof enAi;
  password: typeof enPassword;
  users: typeof enUsers;
  root: typeof enRoot;
  auth: typeof enAuth;
  common: typeof enCommon;
  store: typeof enStore;
};

export const TRANSLATIONS = {
  uk: { administrator: ukAdministrator, atelier: ukAtelier, marketplace: ukMarketplace, ai: ukAi, password: ukPassword, users: ukUsers, root: ukRoot, auth: ukAuth, common: ukCommon, store: ukStore },
  ru: { administrator: ruAdministrator, atelier: ruAtelier, marketplace: ruMarketplace, ai: ruAi, password: ruPassword, users: ruUsers, root: ruRoot, auth: ruAuth, common: ruCommon, store: ruStore },
  en: { administrator: enAdministrator, atelier: enAtelier, marketplace: enMarketplace, ai: enAi, password: enPassword, users: enUsers, root: enRoot, auth: enAuth, common: enCommon, store: enStore },
  tr: { administrator: trAdministrator, atelier: trAtelier, marketplace: trMarketplace, ai: trAi, password: trPassword, users: trUsers, root: trRoot, auth: trAuth, common: trCommon, store: trStore },
} satisfies Record<Locale, Messages>;
