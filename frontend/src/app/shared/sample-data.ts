// Fictional records from the approved design, shown only on screens marked as sample data
// until the matching module is connected. Labels come from the atelier translations.
import type { Tone } from './ui';

export type SampleStatus = 'new' | 'awaitingPrepayment' | 'confirmed' | 'processing' | 'labelCreated' | 'readyToShip'
  | 'inTransit' | 'completed' | 'onHold' | 'cancelled' | 'refunded';
export const STATUS_TONES: Record<SampleStatus, Tone> = {
  new: 'blue', awaitingPrepayment: 'amber', confirmed: 'indigo', processing: 'indigo', labelCreated: 'cyan', readyToShip: 'teal',
  inTransit: 'sky', completed: 'green', onHold: 'orange', cancelled: 'zinc', refunded: 'pink',
};
export type Segment = 'vip' | 'returning' | 'new' | 'atRisk';
export const SEGMENT_TONES: Record<Segment, Tone> = { vip: 'violet', returning: 'blue', new: 'green', atRisk: 'orange' };
export type StockState = 'inStock' | 'lowStock' | 'outOfStock';
export const STOCK_TONES: Record<StockState, Tone> = { inStock: 'green', lowStock: 'amber', outOfStock: 'red' };
export const STOCK_BARS: Record<StockState, string> = { inStock: 'bg-green-500', lowStock: 'bg-amber-500', outOfStock: 'bg-red-500' };

export const SAMPLE_ORDERS = [
  { id: 4821, customer: 'Olena Kovalenko', city: 'Kyiv', date: '28.10 14:32', status: 'new', channel: 'Website', total: 2440 },
  { id: 4820, customer: 'Andrii Melnyk', city: 'Lviv', date: '28.10 12:05', status: 'awaitingPrepayment', channel: 'Prom.ua', total: 1870 },
  { id: 4819, customer: 'Iryna Shevchenko', city: 'Odesa', date: '27.10 19:48', status: 'confirmed', channel: 'Website', total: 2140 },
  { id: 4818, customer: 'Mehmet Yılmaz', city: 'Istanbul', date: '27.10 16:10', status: 'readyToShip', channel: 'Website', total: 3260 },
  { id: 4817, customer: 'Natalia Bondar', city: 'Dnipro', date: '27.10 09:22', status: 'labelCreated', channel: 'Prom.ua', total: 1780 },
  { id: 4816, customer: 'Taras Hrytsenko', city: 'Kharkiv', date: '26.10 21:03', status: 'inTransit', channel: 'Website', total: 890 },
] as const;

export const SAMPLE_CUSTOMERS = [
  { name: 'Olena Kovalenko', email: 'olena.k@example.com', city: 'Kyiv', orders: 9, spend: 14820, last: '28.10', segment: 'vip' },
  { name: 'Andrii Melnyk', email: 'a.melnyk@example.com', city: 'Lviv', orders: 4, spend: 5260, last: '28.10', segment: 'returning' },
  { name: 'Iryna Shevchenko', email: 'iryna.sh@example.com', city: 'Odesa', orders: 1, spend: 1930, last: '27.10', segment: 'new' },
  { name: 'Mehmet Yılmaz', email: 'mehmet.y@example.com', city: 'Istanbul', orders: 6, spend: 8740, last: '27.10', segment: 'returning' },
  { name: 'Natalia Bondar', email: 'n.bondar@example.com', city: 'Dnipro', orders: 2, spend: 2380, last: '26.10', segment: 'returning' },
  { name: 'Taras Hrytsenko', email: 'taras.h@example.com', city: 'Kharkiv', orders: 1, spend: 890, last: '26.10', segment: 'new' },
  { name: 'Svitlana Moroz', email: 's.moroz@example.com', city: 'Kyiv', orders: 12, spend: 19410, last: '25.10', segment: 'vip' },
  { name: 'Dmytro Savchuk', email: 'd.savchuk@example.com', city: 'Vinnytsia', orders: 1, spend: 1290, last: '25.10', segment: 'atRisk' },
] as const;

export const SAMPLE_PRODUCTS = [
  { sku: 'MD-SER-C15', name: 'Vitamin C 15% serum', category: 'Serums', price: 1290, stock: 6, reserved: 2, reorder: 10, sold: 184 },
  { sku: 'MD-CLN-GEN', name: 'Gentle facial cleanser', category: 'Cleansers', price: 640, stock: 4, reserved: 1, reorder: 10, sold: 162 },
  { sku: 'MD-TON-HYD', name: 'Hydrating toner', category: 'Toners', price: 720, stock: 8, reserved: 3, reorder: 12, sold: 131 },
  { sku: 'MD-CRM-BAR', name: 'Barrier repair cream', category: 'Moisturizers', price: 1150, stock: 42, reserved: 5, reorder: 12, sold: 120 },
  { sku: 'MD-SPF-50', name: 'Daily sunscreen SPF 50', category: 'Sun care', price: 890, stock: 67, reserved: 9, reorder: 15, sold: 208 },
  { sku: 'MD-SHP-DLY', name: 'Daily care shampoo', category: 'Hair care', price: 560, stock: 35, reserved: 0, reorder: 10, sold: 74 },
  { sku: 'MD-RET-03', name: 'Retinol 0.3% night serum', category: 'Serums', price: 1420, stock: 19, reserved: 4, reorder: 8, sold: 96 },
  { sku: 'MD-MSK-CLY', name: 'Clay purifying mask', category: 'Masks', price: 780, stock: 0, reserved: 0, reorder: 6, sold: 51 },
] as const;

export function stockState(product: { stock: number; reserved: number; reorder: number }): StockState {
  if (product.stock === 0) return 'outOfStock';
  return product.stock - product.reserved < product.reorder ? 'lowStock' : 'inStock';
}

/** Width of the stock bar as a percentage, consumed through the --bar-size variable. */
export function stockPercent(product: { stock: number; reserved: number; reorder: number }): string {
  return Math.max(2, Math.min(100, Math.round(((product.stock - product.reserved) / (product.reorder * 3)) * 100))) + '%';
}

export type AuditEvent = 'testedConnection' | 'requestedCreation' | 'sentPasswordLink' | 'requestedRemoval' | 'disabledAccount'
  | 'approvedRequest' | 'changedPassword';
export const SAMPLE_AUDIT = [
  { when: '14:41', actor: 'strangedenial', role: 'root', event: 'testedConnection', target: 'OpenAI', tone: 'green' },
  { when: '13:02', actor: 'admin', role: 'administrator', event: 'requestedCreation', target: 'Maksym Horbunov', tone: 'blue' },
  { when: '11:20', actor: 'strangedenial', role: 'root', event: 'sentPasswordLink', target: 'alina.fin', tone: 'violet' },
  { when: '27.10', actor: 's.oliinyk', role: 'viewer', event: 'requestedRemoval', target: 's.oliinyk', tone: 'orange' },
  { when: '27.10', actor: 'strangedenial', role: 'root', event: 'disabledAccount', target: 's.oliinyk', tone: 'red' },
  { when: '24.10', actor: 'strangedenial', role: 'root', event: 'approvedRequest', target: 'alina.fin', tone: 'green' },
  { when: '24.10', actor: 'yulia.sales', role: 'sales_agent', event: 'changedPassword', target: '—', tone: 'zinc' },
] as const;

/** Daily order value for the sample sales chart: this period and the previous one. */
export const SAMPLE_SALES = {
  days: ['22.10', '23.10', '24.10', '25.10', '26.10', '27.10', '28.10'],
  current: [18400, 22150, 19800, 26900, 24300, 31250, 28700],
  previous: [16100, 18900, 20300, 21500, 19900, 24800, 23600],
};

export function money(value: number, locale: string): string {
  return new Intl.NumberFormat(locale, { style: 'currency', currency: 'UAH', maximumFractionDigits: 0 }).format(value);
}
