import type { IconName } from '../shared/icon';
import type { StaffRole } from './roles';

export type NavKey = 'dashboard' | 'overview' | 'orders' | 'customers' | 'products' | 'reports' | 'websiteTracking' | 'team' | 'teams'
  | 'tasks' | 'users' | 'requests' | 'integrations' | 'audit' | 'settings';
export type NavGroupKey = 'store' | 'workspace' | 'administration';
export interface NavItem {
  key: NavKey;
  icon: IconName;
  route: string;
  exact?: boolean;
  count?: 'users' | 'requests';
}
export interface NavGroup { label?: NavGroupKey; items: NavItem[]; }

// Menu visibility is presentation only; Laravel authorizes every request.
export const ROOT_NAV: NavGroup[] = [
  { items: [{ key: 'dashboard', icon: 'home', route: '/root', exact: true }] },
  { label: 'store', items: [
    { key: 'orders', icon: 'cart', route: '/root/orders' },
    { key: 'customers', icon: 'users', route: '/root/customers' },
    { key: 'products', icon: 'box', route: '/root/products' },
    { key: 'websiteTracking', icon: 'trend', route: '/root/website-tracking' },
  ] },
  { label: 'workspace', items: [{ key: 'tasks', icon: 'grid', route: '/root/tasks' }] },
  { label: 'administration', items: [
    { key: 'teams', icon: 'team', route: '/root/teams' },
    { key: 'users', icon: 'user', route: '/root/users', count: 'users' },
    { key: 'requests', icon: 'inbox', route: '/root/requests', count: 'requests' },
    { key: 'integrations', icon: 'plug', route: '/root/integrations' },
    { key: 'audit', icon: 'shield', route: '/root/audit' },
    { key: 'settings', icon: 'settings', route: '/profile' },
  ] },
];

// Administrator keeps the store workspace it had in the standalone pages; other roles have
// no connected store module yet, so they see only their team and their own settings.
const ADMINISTRATOR_NAV: NavGroup[] = [
  { label: 'store', items: [
    { key: 'overview', icon: 'home', route: '/dashboard', exact: true },
    { key: 'orders', icon: 'cart', route: '/dashboard/orders' },
    { key: 'customers', icon: 'users', route: '/dashboard/customers' },
    { key: 'products', icon: 'box', route: '/dashboard/products' },
    { key: 'reports', icon: 'chart', route: '/dashboard/reports' },
    { key: 'websiteTracking', icon: 'trend', route: '/dashboard/website-tracking' },
  ] },
  { label: 'workspace', items: [
    { key: 'tasks', icon: 'grid', route: '/dashboard/tasks' },
    { key: 'team', icon: 'team', route: '/dashboard/team' },
    { key: 'settings', icon: 'settings', route: '/profile' },
  ] },
];
const SPECIALIST_NAV: NavGroup[] = [
  { label: 'workspace', items: [
    { key: 'tasks', icon: 'grid', route: '/dashboard/tasks' },
    { key: 'team', icon: 'team', route: '/dashboard', exact: true },
    { key: 'settings', icon: 'settings', route: '/profile' },
  ] },
];

export function staffNav(role: StaffRole): NavGroup[] {
  return role === 'administrator' ? ADMINISTRATOR_NAV : SPECIALIST_NAV;
}
