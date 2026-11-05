import { effect, inject, Injectable, signal } from '@angular/core';
import { Auth } from '../../core/auth';
import { sampleTasks, type TaskOrder } from './task-model';

// Session-memory design state only. Navigating to Orders and back preserves the preview;
// refreshing, resetting, or changing the authenticated account clears it.
@Injectable({ providedIn: 'root' })
export class TaskPreview {
  private readonly auth = inject(Auth);
  private owner = this.auth.user()?.id;
  readonly tasks = signal(sampleTasks());
  readonly actor = signal('olena');
  readonly selectedId = signal<number | null>(101);
  readonly orderDraft = signal<TaskOrder | null>(null);
  private sequence = 100;
  nextEventId(): number { return ++this.sequence; }
  constructor() {
    effect(() => {
      const owner = this.auth.user()?.id;
      if (owner === this.owner) return;
      this.owner = owner;
      this.tasks.set(sampleTasks()); this.actor.set('olena'); this.selectedId.set(101); this.orderDraft.set(null);
    });
  }
}
