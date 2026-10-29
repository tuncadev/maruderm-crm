import type { IconName } from '../shared/icon';
import type { StaffRole } from './roles';

export type NavKey = 'dashboard' | 'overview' | 'orders' | 'customers' | 'products' | 'reports' | 'team' | 'teams'
  | 'users' | 'requests' | 'integrations' | 'audit' | 'settings';
export type NavGroupKey = 'store' | 'workspace' | 'administration';
export interface NavItem {
  key: NavKey;
  icon: IconName;
  route?: string;
  /** Pages still served by the standalone Administrator workspace open as ordinary links. */
  href?: string;
  exact?: boolean;
  count?: 'users' | 'requests';
}
export interface NavGroup { label?: NavGroupKey; items: NavItem[]; }

const STORE_WORKSPACE = '/prototypes/administrator/index.html';

// Menu visibility is presentation only; Laravel authorizes every request.
export const ROOT_NAV: NavGroup[] = [
  { items: [{ key: 'dashboard', icon: 'home', route: '/root', exact: true }] },
  { label: 'store', items: [
    { key: 'orders', icon: 'cart', href: `${STORE_WORKSPACE}#orders` },
    { key: 'customers', icon: 'users', route: '/root/customers' },
    { key: 'products', icon: 'box', route: '/root/products' },
  ] },
  { label: 'administration', items: [
    { key: 'teams', icon: 'team', route: '/root/teams' },
    { key: 'users', icon: 'user', route: '/root/users', count: 'users' },
    { key: 'requests', icon: 'inbox', route: '/root/requests', count: 'requests' },
    { key: 'integrations', icon: 'plug', route: '/root/integrations' },
    { key: 'audit', icon: 'shield', route: '/root/audit' },
    { key: 'settings', icon: 'settings', route: '/profile' },
  ] },
];

// Mirrors RoleName permission groups: operational, financial, sales, warehouse.
const SEES: Record<'customers' | 'products' | 'reports', readonly StaffRole[]> = {
  customers: ['administrator', 'manager', 'sales_agent'],
  products: ['administrator', 'manager', 'warehouse_operator'],
  reports: ['administrator', 'manager', 'accountant'],
};

export function staffNav(role: StaffRole): NavGroup[] {
  const administrator = role === 'administrator';
  const store: NavItem[] = [
    administrator
      ? { key: 'overview', icon: 'home', href: STORE_WORKSPACE }
      : { key: 'overview', icon: 'home', route: '/dashboard', exact: true },
    ...(administrator ? [{ key: 'orders', icon: 'cart', href: `${STORE_WORKSPACE}#orders` } as NavItem] : []),
    ...(SEES.customers.includes(role) ? [{ key: 'customers', icon: 'users', route: '/dashboard/customers' } as NavItem] : []),
    ...(SEES.products.includes(role) ? [{ key: 'products', icon: 'box', route: '/dashboard/products' } as NavItem] : []),
    ...(SEES.reports.includes(role) ? [administrator
      ? { key: 'reports', icon: 'chart', href: `${STORE_WORKSPACE}#reports` } as NavItem
      : { key: 'reports', icon: 'chart', route: '/dashboard', exact: true } as NavItem] : []),
  ];
  return [
    { label: 'store', items: store },
    { label: 'workspace', items: [
      { key: 'team', icon: 'team', route: '/dashboard/team' },
      ...(administrator ? [{ key: 'integrations', icon: 'plug', route: '/dashboard/integrations' } as NavItem] : []),
      { key: 'settings', icon: 'settings', route: '/profile' },
    ] },
  ];
}
