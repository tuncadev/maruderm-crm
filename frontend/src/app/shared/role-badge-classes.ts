import { type StaffRole } from '../core/roles';
import styles from './role-badge-styles.json';

const variants = styles.roles satisfies Record<StaffRole, string>;

export function roleBadgeClasses(role: string | undefined): string {
  const key = role && Object.hasOwn(variants, role) ? role as StaffRole : 'viewer';
  return `${styles.base} ${variants[key]}`;
}
