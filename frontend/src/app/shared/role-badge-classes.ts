import { type StaffRole } from '../core/roles';
import styles from './role-badge-styles.json';

const variants = styles.roles satisfies Record<StaffRole, { badge: string; username: string }>;

function roleVariant(role: string | undefined) {
  const key = role && Object.hasOwn(variants, role) ? role as StaffRole : 'viewer';
  return variants[key];
}

export function roleBadgeClasses(role: string | undefined): string {
  return `${styles.base} ${roleVariant(role).badge}`;
}

export function roleTextClasses(role: string | undefined): string {
  return roleVariant(role).username;
}
