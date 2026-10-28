export const STAFF_ROLES = ['root', 'administrator', 'manager', 'sales_agent', 'warehouse_operator', 'accountant', 'viewer'] as const;
export type StaffRole = typeof STAFF_ROLES[number];

// Day palettes keep every role recognizable; Appearance supplies matching night palettes.
export const STAFF_THEMES = {
  root: { accent: '#365f9c', page: '#edf2f8', header: '#dde6f3', line: '#aebdd2', ink: '#23354e', muted: '#52647e' },
  administrator: { accent: '#31765e', page: '#f1f6f3', header: '#e0ece5', line: '#bfcec5', ink: '#213d34', muted: '#526c60' },
  manager: { accent: '#245da1', page: '#eff5fc', header: '#dce9f9', line: '#b6cde8', ink: '#193a64', muted: '#4d6687' },
  sales_agent: { accent: '#8b6511', page: '#fbf7e9', header: '#f4e6b6', line: '#d9c791', ink: '#574216', muted: '#786536' },
  warehouse_operator: { accent: '#a8442e', page: '#fcf1ec', header: '#f7dacc', line: '#dfb9a8', ink: '#673626', muted: '#8a5b49' },
  accountant: { accent: '#7141a1', page: '#f6f0fc', header: '#e8daf7', line: '#cdb5e6', ink: '#4a2d67', muted: '#735a8c' },
  viewer: { accent: '#526473', page: '#f2f5f7', header: '#dfe6eb', line: '#b8c5d0', ink: '#2e424f', muted: '#5c707e' },
} satisfies Record<StaffRole, {accent: string; page: string; header: string; line: string; ink: string; muted: string}>;
