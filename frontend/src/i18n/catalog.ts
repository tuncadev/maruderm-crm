import enWebsiteAudience from './locales/en/website-audience.json';
import ukWebsiteAudience from './locales/uk/website-audience.json';
import ruWebsiteAudience from './locales/ru/website-audience.json';
import trWebsiteAudience from './locales/tr/website-audience.json';
import trWebsiteTracking from './locales/tr/website-tracking.json';
import ruWebsiteTracking from './locales/ru/website-tracking.json';
import ukWebsiteTracking from './locales/uk/website-tracking.json';
import enWebsiteTracking from './locales/en/website-tracking.json';
import enAudit from './locales/en/audit.json';
import ukAudit from './locales/uk/audit.json';
import ruAudit from './locales/ru/audit.json';
import trAudit from './locales/tr/audit.json';
import enTasks from './locales/en/tasks.json';
import ukTasks from './locales/uk/tasks.json';
import ruTasks from './locales/ru/tasks.json';
import trTasks from './locales/tr/tasks.json';
import enStatuses from './locales/en/statuses.json';
import ukStatuses from './locales/uk/statuses.json';
import ruStatuses from './locales/ru/statuses.json';
import trStatuses from './locales/tr/statuses.json';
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
import enChat from './locales/en/chat.json';
import ukChat from './locales/uk/chat.json';
import ruChat from './locales/ru/chat.json';
import trChat from './locales/tr/chat.json';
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
import enShipping from './locales/en/shipping.json';
import ukShipping from './locales/uk/shipping.json';
import ruShipping from './locales/ru/shipping.json';
import trShipping from './locales/tr/shipping.json';
import enServices from './locales/en/services.json';
import ukServices from './locales/uk/services.json';
import ruServices from './locales/ru/services.json';
import trServices from './locales/tr/services.json';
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
  websiteTracking: typeof enWebsiteTracking;
  websiteAudience: typeof enWebsiteAudience;
  audit: typeof enAudit;
  tasks: typeof enTasks;
  statuses: typeof enStatuses;
  administrator: typeof enAdministrator;
  atelier: typeof enAtelier;
  marketplace: typeof enMarketplace;
  ai: typeof enAi;
  chat: typeof enChat;
  password: typeof enPassword;
  users: typeof enUsers;
  root: typeof enRoot;
  auth: typeof enAuth;
  common: typeof enCommon;
  store: typeof enStore;
  shipping: typeof enShipping;
  services: typeof enServices;
};

export const TRANSLATIONS = {
  uk: { websiteTracking: ukWebsiteTracking, websiteAudience: ukWebsiteAudience, audit: ukAudit, tasks: ukTasks, statuses: ukStatuses, administrator: ukAdministrator, atelier: ukAtelier, marketplace: ukMarketplace, ai: ukAi, chat: ukChat, password: ukPassword, users: ukUsers, root: ukRoot, auth: ukAuth, common: ukCommon, store: ukStore, shipping: ukShipping, services: ukServices },
  ru: { websiteTracking: ruWebsiteTracking, websiteAudience: ruWebsiteAudience, audit: ruAudit, tasks: ruTasks, statuses: ruStatuses, administrator: ruAdministrator, atelier: ruAtelier, marketplace: ruMarketplace, ai: ruAi, chat: ruChat, password: ruPassword, users: ruUsers, root: ruRoot, auth: ruAuth, common: ruCommon, store: ruStore, shipping: ruShipping, services: ruServices },
  en: { websiteTracking: enWebsiteTracking, websiteAudience: enWebsiteAudience, audit: enAudit, tasks: enTasks, statuses: enStatuses, administrator: enAdministrator, atelier: enAtelier, marketplace: enMarketplace, ai: enAi, chat: enChat, password: enPassword, users: enUsers, root: enRoot, auth: enAuth, common: enCommon, store: enStore, shipping: enShipping, services: enServices },
  tr: { websiteTracking: trWebsiteTracking, websiteAudience: trWebsiteAudience, audit: trAudit, tasks: trTasks, statuses: trStatuses, administrator: trAdministrator, atelier: trAtelier, marketplace: trMarketplace, ai: trAi, chat: trChat, password: trPassword, users: trUsers, root: trRoot, auth: trAuth, common: trCommon, store: trStore, shipping: trShipping, services: trServices },
} satisfies Record<Locale, Messages>;
