export type TaskState = 'todo' | 'progress' | 'review' | 'done';
export type TaskPriority = 'normal' | 'high';
export const TASK_SUBJECTS = ['order', 'delivery', 'payment', 'stock', 'customer', 'general', 'custom'] as const;
export type TaskSubject = typeof TASK_SUBJECTS[number];
export const TASK_STATES: readonly TaskState[] = ['todo', 'progress', 'review', 'done'];
export interface TaskPerson { id: string; username: string; roles: string[]; active: boolean; initials: string; }
export interface TaskOrder { id: string | number; number: string; source: string; account?: number; }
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
export interface TaskCard {
  id: number;
  title: string;
  description: string;
  subject?: TaskSubject;
  customSubject?: string;
  order?: TaskOrder;
  hasOrder: boolean;
  assignee: string;
  creator: string;
  state: TaskState;
  priority: TaskPriority;
  due: string;
  related: string;
  followers: string[];
  events: TaskEvent[];
  people: TaskPerson[];
  version: number;
  mentionedMe: boolean;
  hasEarlier: boolean;
}
export type TaskScope = 'all' | 'mine' | 'assigned' | 'following' | 'mentioned';
export interface TaskFilter { scope: TaskScope; search: string; assignee_id: string; }
export interface CreateTask {
  request_key: string; title: string; description: string; subject: TaskSubject | null; custom_subject: string | null;
  assignee_id: number; due: string | null; priority: TaskPriority; order: { id: string; source: string; account?: number } | null;
}
