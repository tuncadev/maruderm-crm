import { STAFF_ROLES, type StaffRole } from './roles';

// Shared by role badges and user identities in every workspace.
const ROLE_COLORS: Record<StaffRole, { day: string; night: string }> = {
  root: { day: '#3655a5', night: '#b8caff' },
  administrator: { day: '#236344', night: '#9cddb6' },
  manager: { day: '#086b7b', night: '#8edce9' },
  sales_agent: { day: '#795706', night: '#f1d17f' },
  warehouse_operator: { day: '#993c1e', night: '#ffb89f' },
  accountant: { day: '#733899', night: '#dfb4ff' },
  viewer: { day: '#505d6b', night: '#c7d0d9' },
};

export function primaryRole(roles: readonly string[]): StaffRole | undefined {
  return STAFF_ROLES.find(role => roles.includes(role));
}

export function roleColor(role: string | undefined, mode: 'day' | 'night'): string {
  return ROLE_COLORS[role as StaffRole]?.[mode] || 'var(--muted)';
}
