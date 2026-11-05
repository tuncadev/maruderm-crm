import type { StaffRole } from '../../core/roles';

export type TaskState = 'todo' | 'progress' | 'review' | 'done';
export type TaskPriority = 'normal' | 'high';
export interface SamplePerson { id: string; role: StaffRole; initials: string; }
export interface TaskEvent {
  id: number;
  actor: string;
  kind: 'created' | 'assignedEvent' | 'handedEvent' | 'statusEvent' | 'followedEvent' | 'unfollowedEvent' | 'commentedEvent';
  target?: string;
  state?: TaskState;
  text?: string;
  mentions?: string[];
  at: string;
}
export const TASK_SUBJECTS = ['order', 'delivery', 'payment', 'stock', 'customer', 'general', 'custom'] as const;
export type TaskSubject = typeof TASK_SUBJECTS[number];
export interface TaskOrder { id: string | number; number: string; source: string; account?: number; sample?: boolean; }
export interface TaskCard {
  subject?: TaskSubject;
  customSubject?: string;
  order?: TaskOrder;
  id: number;
  sample?: '1' | '2' | '3' | '4' | '5' | '6';
  title?: string;
  description?: string;
  assignee: string;
  creator: string;
  state: TaskState;
  priority: TaskPriority;
  due: string;
  related: string;
  followers: string[];
  events: TaskEvent[];
}

// Deliberately fictional identities. This design preview never loads the user directory,
// persists task data, grants permissions, or sends notifications.
export const SAMPLE_PEOPLE: readonly SamplePerson[] = [
  { id: 'olena', role: 'administrator', initials: 'OL' },
  { id: 'maksym', role: 'manager', initials: 'MK' },
  { id: 'anna', role: 'sales_agent', initials: 'AN' },
  { id: 'dmytro', role: 'warehouse_operator', initials: 'DM' },
  { id: 'iryna', role: 'accountant', initials: 'IR' },
];
export const TASK_STATES: readonly TaskState[] = ['todo', 'progress', 'review', 'done'];

export function sampleTasks(): TaskCard[] {
  const people = ['anna', 'dmytro', 'iryna', 'anna', 'dmytro', 'maksym'];
  const states: TaskState[] = ['progress', 'todo', 'review', 'todo', 'progress', 'done'];
  return people.map((assignee, i) => ({
    id: 101 + i, sample: String(i + 1) as TaskCard['sample'], assignee,
    creator: i % 2 ? 'maksym' : 'olena', state: states[i],
    priority: i === 0 || i === 2 ? 'high' : 'normal',
    due: `2026-11-${String(6 + i).padStart(2, '0')}`,
    subject: (['delivery', 'order', 'payment', 'customer', 'stock', 'general'] as const)[i],
    order: i < 3 ? { id: 401 + i, number: `DEMO-${401 + i}`, source: 'woocommerce', sample: true } : undefined,
    related: i < 3 ? `DEMO-${401 + i}` : '',
    followers: i === 0 ? ['olena', 'maksym'] : ['maksym'],
    events: [
      { id: 1, actor: i % 2 ? 'maksym' : 'olena', kind: 'created', at: '2026-11-05T09:00:00Z' },
      ...(i === 0 ? [{ id: 2, actor: 'maksym', kind: 'commentedEvent' as const, mentions: ['anna'], at: '2026-11-05T09:15:00Z' }] : []),
    ],
  }));
}
