import { type StaffRole } from '../core/roles';
import styles from './role-badge-styles.json';

const variants = styles.roles satisfies Record<StaffRole, string>;

function roleVariant(role: string | undefined): string {
  const key = role && Object.hasOwn(variants, role) ? role as StaffRole : 'viewer';
  return variants[key];
}

export function roleBadgeClasses(role: string | undefined): string {
  return `${styles.base} ${roleVariant(role)}`;
}

export function roleTextClasses(role: string | undefined): string {
  return roleVariant(role).split(' ').filter(value => value.startsWith('text-') || value.startsWith('dark:text-')).join(' ');
}
