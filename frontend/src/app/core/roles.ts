export const STAFF_ROLES = ['root', 'administrator', 'manager', 'sales_agent', 'warehouse_operator', 'accountant', 'viewer'] as const;
export type StaffRole = typeof STAFF_ROLES[number];

export function primaryRole(roles: readonly string[]): StaffRole | undefined {
  return STAFF_ROLES.find(role => roles.includes(role));
}
