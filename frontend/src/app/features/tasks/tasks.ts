import { DOCUMENT } from '@angular/common';
import { Component, computed, effect, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router } from '@angular/router';
import { Auth } from '../../core/auth';
import { TaskPreview } from './task-preview';
import { TaskOrderPicker } from './task-order-picker';
import { Branding } from '../../core/branding';
import { LocaleService } from '../../core/locale';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { Icon } from '../../shared/icon';
import { RoleBadge } from '../../shared/role-badge';
import { StatusLabels } from '../../shared/status-labels';
import { UI, TONES } from '../../shared/ui';
import { UserLabel } from '../../shared/user-label';
import { SAMPLE_PEOPLE, TASK_STATES, TASK_SUBJECTS, sampleTasks, type TaskSubject, type TaskOrder, type TaskCard, type TaskEvent, type TaskState, type TaskPriority } from './task-model';

type Scope = 'all' | 'mine' | 'assigned' | 'following' | 'mentioned';
@Component({
  selector: 'crm-tasks',
  imports: [FormsModule, Icon, RoleBadge, UserLabel, TaskOrderPicker],
  templateUrl: './tasks.html',
  host: { class: 'block w-full' },
})
export class Tasks {
  private readonly preview = inject(TaskPreview);
  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);
  private readonly auth = inject(Auth);
  protected readonly subjects = TASK_SUBJECTS;
  protected readonly base = this.auth.isRoot() ? '/root/tasks' : '/dashboard/tasks';
  protected subjectDraft: TaskSubject | '' = '';
  protected customSubjectDraft = '';
  protected orderDraft: TaskOrder | null = null;
  protected readonly ui = UI;
  protected readonly tones = TONES;
  protected readonly labels = inject(StatusLabels);
  private readonly locale = inject(LocaleService);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].tasks);
  protected readonly people = SAMPLE_PEOPLE;
  protected readonly states = TASK_STATES;
  protected readonly scopes: readonly Scope[] = ['all', 'mine', 'assigned', 'following', 'mentioned'];
  protected readonly tasks = this.preview.tasks;
  protected readonly actor = this.preview.actor;
  protected readonly scope = signal<Scope>('all');
  protected readonly search = signal('');
  protected readonly personFilter = signal('');
  protected readonly selectedId = this.preview.selectedId;
  protected readonly selected = computed(() => this.tasks().find(t => t.id === this.selectedId()));
  protected readonly visible = computed(() => this.tasks().filter(t => {
    const scope = this.scope();
    const actor = this.actor();
    return (scope !== 'mine' || t.assignee === actor)
      && (scope !== 'assigned' || t.creator === actor)
      && (scope !== 'following' || t.followers.includes(actor))
      && (scope !== 'mentioned' || t.events.some(e => e.mentions?.includes(actor)))
      && (!this.personFilter() || t.assignee === this.personFilter())
      && `${this.title(t)} ${this.description(t)} ${this.subject(t)} ${t.related} ${t.id}`.toLocaleLowerCase(this.locale.language()).includes(this.search().toLocaleLowerCase(this.locale.language()));
  }));
  protected readonly creating = signal(false);
  protected readonly handing = signal(false);
  protected readonly showMentions = signal(false);
  protected readonly notice = signal('');
  protected titleDraft = '';
  protected descriptionDraft = '';
  protected assigneeDraft = 'anna';
  protected dueDraft = '';
  protected priorityDraft: TaskPriority = 'normal';
  protected commentDraft = '';
  protected handoffTo = 'maksym';
  protected handoffNote = '';
  protected readonly handoffError = signal(false);

  constructor() {
    if (this.route.snapshot.data['create']) {
      this.creating.set(true); this.assigneeDraft = this.actor();
      this.orderDraft = this.preview.orderDraft();
      if (this.orderDraft) this.subjectDraft = 'order';
      this.preview.orderDraft.set(null);
    }
    const document = inject(DOCUMENT);
    const branding = inject(Branding);
    effect(() => { document.title = `${this.creating() ? this.copy().newTask : this.copy().title} | ${branding.name()} CRM`; });
  }
  protected title(t: TaskCard): string { return t.sample ? this.copy().samples[t.sample].title : t.title || ''; }
  protected description(t: TaskCard): string { return t.sample ? this.copy().samples[t.sample].description : t.description || ''; }
  protected person(id: string) { return this.people.find(p => p.id === id) || this.people[0]; }
  protected column(state: TaskState) { return this.visible().filter(t => t.state === state); }
  protected tone(state: TaskState): string { return this.tones[({ todo: 'zinc', progress: 'blue', review: 'amber', done: 'green' } as const)[state]]; }
  protected date(value: string, time = false): string {
    if (!value) return '—';
    return new Intl.DateTimeFormat(this.locale.language(), time ? { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' } : { day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(time ? value : `${value}T12:00:00`));
  }
  protected select(t: TaskCard): void {
    this.selectedId.set(t.id); this.commentDraft = ''; this.handing.set(false); this.showMentions.set(false); this.handoffError.set(false);
  }
  protected startCreate(): void { this.preview.orderDraft.set(null); void this.router.navigateByUrl(`${this.base}/new`); }
  protected cancelCreate(): void { this.preview.orderDraft.set(null); void this.router.navigateByUrl(this.base); }
  protected subject(t: TaskCard): string { return t.subject === 'custom' ? t.customSubject || this.copy().noSubject : t.subject ? this.copy().subjects[t.subject] : this.copy().noSubject; }
  protected chooseOrder(order: TaskOrder | null): void { this.orderDraft = order; }
  protected columnEdge(state: TaskState): string { return ({ todo: 'border-t-zinc-500', progress: 'border-t-blue-600', review: 'border-t-amber-600', done: 'border-t-green-600' })[state]; }
  protected create(): void {
    if (!this.titleDraft.trim() || (this.subjectDraft === 'custom' && !this.customSubjectDraft.trim())) return;
    const task: TaskCard = {
      id: Math.max(...this.tasks().map(t => t.id)) + 1, title: this.titleDraft.trim(), description: this.descriptionDraft.trim(),
      assignee: this.assigneeDraft, creator: this.actor(), state: 'todo', priority: this.priorityDraft, due: this.dueDraft,
      subject: this.subjectDraft || undefined, customSubject: this.subjectDraft === 'custom' ? this.customSubjectDraft.trim() : undefined,
      order: this.orderDraft || undefined, related: this.orderDraft?.number || '', followers: [this.actor()], events: [this.event('created')],
    };
    this.tasks.update(items => [...items, task]); this.select(task); this.creating.set(false);
    this.scope.set('all'); this.search.set(''); this.personFilter.set(''); this.notice.set(this.copy().createdNotice);
    void this.router.navigateByUrl(this.base);
  }
  protected assign(id: number, person: string): void {
    const task = this.tasks().find(t => t.id === id);
    if (!task || task.assignee === person) return;
    this.update(id, { assignee: person }, this.event('assignedEvent', { target: person }));
  }
  protected setState(id: number, value: string): void {
    if (!this.states.includes(value as TaskState)) return;
    const state = value as TaskState;
    if (this.tasks().find(t => t.id === id)?.state === state) return;
    this.update(id, { state }, this.event('statusEvent', { state }));
  }
  protected follow(t: TaskCard): void {
    const following = t.followers.includes(this.actor());
    this.update(t.id, { followers: following ? t.followers.filter(p => p !== this.actor()) : [...t.followers, this.actor()] }, this.event(following ? 'unfollowedEvent' : 'followedEvent'));
  }
  protected startHandoff(t: TaskCard): void {
    this.handoffTo = this.people.find(p => p.id !== t.assignee)!.id; this.handoffNote = ''; this.handoffError.set(false); this.handing.set(true);
  }
  protected handoff(t: TaskCard): void {
    if (this.handoffTo === t.assignee || !this.handoffNote.trim()) { this.handoffError.set(true); return; }
    this.update(t.id, { assignee: this.handoffTo }, this.event('handedEvent', { target: this.handoffTo, text: this.handoffNote.trim() })); this.handing.set(false);
  }
  protected mention(id: string, textarea: HTMLTextAreaElement): void {
    this.commentDraft = this.commentDraft.replace(/@$/, '');
    this.commentDraft += `${this.commentDraft && !this.commentDraft.endsWith(' ') ? ' ' : ''}@${id} `;
    this.showMentions.set(false); textarea.focus();
  }
  protected comment(t: TaskCard): void {
    const text = this.commentDraft.trim();
    if (!text) return;
    const mentions = this.people.filter(p => new RegExp(`(^|\\W)@${p.id}(?![\\w])`, 'i').test(text)).map(p => p.id);
    this.update(t.id, {}, this.event('commentedEvent', { text, mentions })); this.commentDraft = ''; this.showMentions.set(false); this.notice.set(this.copy().commentNotice);
  }
  protected reset(): void {
    this.tasks.set(sampleTasks()); this.selectedId.set(101); this.creating.set(false); this.handing.set(false); this.showMentions.set(false);
    this.commentDraft = ''; this.scope.set('all'); this.search.set(''); this.personFilter.set(''); this.notice.set(this.copy().resetNotice);
  }
  private event(kind: TaskEvent['kind'], extra: Partial<TaskEvent> = {}): TaskEvent {
    return { id: this.preview.nextEventId(), actor: this.actor(), kind, at: new Date().toISOString(), ...extra };
  }
  private update(id: number, patch: Partial<TaskCard>, event: TaskEvent): void {
    this.tasks.update(items => items.map(t => t.id === id ? { ...t, ...patch, events: [...t.events, event] } : t)); this.notice.set(this.copy().updatedNotice);
  }
}
