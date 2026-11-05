import { DOCUMENT } from '@angular/common';
import { Component, computed, DestroyRef, effect, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router } from '@angular/router';
import { primaryRole } from '../../core/roles';
import { Auth } from '../../core/auth';
import { Branding } from '../../core/branding';
import { LocaleService } from '../../core/locale';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { Icon } from '../../shared/icon';
import { RoleBadge } from '../../shared/role-badge';
import { StatusLabels } from '../../shared/status-labels';
import { UI, TONES } from '../../shared/ui';
import { UserLabel } from '../../shared/user-label';
import { TaskData } from './task-data';
import { TaskOrderPicker } from './task-order-picker';
import { TASK_STATES, TASK_SUBJECTS, type TaskSubject, type TaskOrder, type TaskCard, type TaskPriority, type TaskScope } from './task-model';

@Component({
  selector: 'crm-tasks', imports: [FormsModule, Icon, RoleBadge, UserLabel, TaskOrderPicker],
  templateUrl: './tasks.html', host: { class: 'block w-full' },
})
export class Tasks {
  protected readonly data = inject(TaskData);
  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);
  private readonly auth = inject(Auth);
  protected readonly subjects = TASK_SUBJECTS;
  protected readonly base = this.auth.isRoot() ? '/root/tasks' : '/dashboard/tasks';
  protected readonly actor = computed(() => String(this.auth.user()?.id || ''));
  protected readonly ui = UI;
  protected readonly tones = TONES;
  protected readonly labels = inject(StatusLabels);
  private readonly locale = inject(LocaleService);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].tasks);
  protected readonly errorMessage = computed(() => {
    const key = this.data.error() as 'loadError' | 'conflictError' | 'validationError' | 'accessError' | 'saveError';
    return key ? this.copy()[key] : '';
  });
  protected readonly isAssignee = (person: {id: string}) => person.id === this.assigneeDraft;
  protected role(id: string) { return primaryRole(this.person(id).roles) || 'viewer'; }
  protected readonly states = TASK_STATES;
  protected readonly scopes: readonly TaskScope[] = ['all', 'mine', 'assigned', 'following', 'mentioned'];
  protected readonly tasks = this.data.tasks;
  protected readonly selected = this.data.selected;
  protected readonly selectedId = computed(() => this.selected()?.id);
  protected readonly people = computed(() => {
    const people = [...this.tasks().flatMap(t => t.people), ...(this.selected()?.people || []), ...this.data.people()];
    return [...new Map(people.map(p => [p.id, p])).values()];
  });
  protected readonly assignable = computed(() => this.data.people().filter(p => p.active));
  protected readonly scope = signal<TaskScope>('all');
  protected readonly search = signal('');
  protected readonly personFilter = signal('');
  protected readonly visible = this.tasks;
  protected readonly creating = signal(!!this.route.snapshot.data['create']);
  protected readonly handing = signal(false);
  protected readonly showMentions = signal(false);
  protected readonly notice = signal('');
  protected titleDraft = '';
  protected descriptionDraft = '';
  protected assigneeDraft = this.actor();
  protected dueDraft = '';
  protected priorityDraft: TaskPriority = 'normal';
  protected subjectDraft: TaskSubject | '' = '';
  protected customSubjectDraft = '';
  protected orderDraft: TaskOrder | null = null;
  protected commentDraft = '';
  protected handoffTo = '';
  protected handoffNote = '';
  protected readonly handoffError = signal(false);
  private createKey = crypto.randomUUID();
  private commentKey = crypto.randomUUID();
  private filterTimer?: ReturnType<typeof setTimeout>;
  private canNavigate = false;

  constructor() {
    if (this.creating()) {
      this.orderDraft = this.data.orderDraft();
      if (this.orderDraft) this.subjectDraft = 'order';
      this.data.orderDraft.set(null);
    }
    void this.data.loadPeople();
    const document = inject(DOCUMENT);
    const branding = inject(Branding);
    effect(() => { document.title = `${this.creating() ? this.copy().newTask : this.copy().title} | ${branding.name()} CRM`; });
    effect(() => {
      const filter = { scope: this.scope(), search: this.search(), assignee_id: this.personFilter() };
      if (this.creating()) return;
      clearTimeout(this.filterTimer);
      this.filterTimer = setTimeout(() => { void this.data.load(filter); }, 250);
    });
    inject(DestroyRef).onDestroy(() => clearTimeout(this.filterTimer));
  }
  protected title(t: TaskCard): string { return t.title; }
  protected description(t: TaskCard): string { return t.description; }
  protected person(id: string) { return this.people().find(p => p.id === id) || { id, username: this.copy().unavailableUser, roles: ['viewer'], initials: '—', active: false }; }
  protected column(state: typeof TASK_STATES[number]) { return this.visible().filter(t => t.state === state); }
  protected tone(state: typeof TASK_STATES[number]): string { return this.tones[({ todo: 'zinc', progress: 'blue', review: 'amber', done: 'green' } as const)[state]]; }
  protected date(value: string, time = false): string {
    if (!value) return '—';
    return new Intl.DateTimeFormat(this.locale.language(), time ? { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' } : { day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(time ? value : `${value}T12:00:00`));
  }
  protected select(t: TaskCard): void {
    if (this.data.busy()) return;
    this.commentDraft = ''; this.commentKey = crypto.randomUUID(); this.handing.set(false); this.showMentions.set(false); this.handoffError.set(false);
    void this.data.select(t.id);
  }
  protected startCreate(): void { this.data.orderDraft.set(null); void this.router.navigateByUrl(`${this.base}/new`); }
  protected cancelCreate(): void { this.data.orderDraft.set(null); void this.router.navigateByUrl(this.base); }
  protected subject(t: TaskCard): string { return t.subject === 'custom' ? t.customSubject || this.copy().noSubject : t.subject ? this.copy().subjects[t.subject] : this.copy().noSubject; }
  protected chooseOrder(order: TaskOrder | null): void { this.orderDraft = order; this.resetCreateKey(); }
  protected resetCreateKey(): void { this.createKey = crypto.randomUUID(); }
  protected commentChanged(text: string): void { this.commentDraft = text; this.commentKey = crypto.randomUUID(); }
  protected columnEdge(state: typeof TASK_STATES[number]): string { return ({ todo: 'border-t-zinc-500', progress: 'border-t-blue-600', review: 'border-t-amber-600', done: 'border-t-green-600' })[state]; }
  protected async create(): Promise<void> {
    if (this.canNavigate || !this.titleDraft.trim() || !this.assigneeDraft || (this.subjectDraft === 'custom' && !this.customSubjectDraft.trim())) return;
    const order = this.orderDraft;
    const success = await this.data.create({ request_key: this.createKey, title: this.titleDraft.trim(), description: this.descriptionDraft.trim(),
      subject: this.subjectDraft || null, custom_subject: this.subjectDraft === 'custom' ? this.customSubjectDraft.trim() : null,
      assignee_id: Number(this.assigneeDraft), priority: this.priorityDraft, due: this.dueDraft || null,
      order: order ? { id: String(order.id), source: order.source, ...(order.account ? { account: order.account } : {}) } : null });
    if (success) { this.canNavigate = true; void this.router.navigateByUrl(this.base); }
  }
  protected async assign(id: number, person: string): Promise<void> {
    const task = this.selected();
    if (!task || task.id !== id || task.assignee === person) return;
    if (await this.data.update(task, { assignee_id: Number(person) })) this.notice.set(this.copy().updatedNotice);
  }
  protected async setState(id: number, state: string): Promise<void> {
    const task = this.selected();
    if (!task || task.id !== id || task.state === state) return;
    if (await this.data.update(task, { state })) this.notice.set(this.copy().updatedNotice);
  }
  protected async follow(t: TaskCard): Promise<void> { await this.data.follow(t, !t.followers.includes(this.actor())); }
  protected startHandoff(t: TaskCard): void {
    this.handoffTo = this.assignable().find(p => p.id !== t.assignee)?.id || ''; this.handoffNote = ''; this.handoffError.set(false); this.handing.set(true);
  }
  protected async handoff(t: TaskCard): Promise<void> {
    if (!this.handoffTo || this.handoffTo === t.assignee || !this.handoffNote.trim()) { this.handoffError.set(true); return; }
    if (await this.data.update(t, { assignee_id: Number(this.handoffTo), handoff_note: this.handoffNote.trim() })) this.handing.set(false);
  }
  protected mention(id: string, textarea: HTMLTextAreaElement): void {
    this.commentDraft = this.commentDraft.replace(/@$/, '');
    this.commentKey = crypto.randomUUID();
    this.commentDraft += `${this.commentDraft && !this.commentDraft.endsWith(' ') ? ' ' : ''}@${this.person(id).username} `;
    this.showMentions.set(false); textarea.focus();
  }
  protected async comment(t: TaskCard): Promise<void> {
    const text = this.commentDraft.trim();
    if (!text) return;
    if (await this.data.comment(t, text, this.commentKey)) { this.commentDraft = ''; this.commentKey = crypto.randomUUID(); this.showMentions.set(false); this.notice.set(this.copy().commentNotice); }
  }
  protected refresh(): void { void this.data.loadPeople(); void this.data.load({ scope: this.scope(), search: this.search(), assignee_id: this.personFilter() }); }
  protected more(): void { void this.data.load({ scope: this.scope(), search: this.search(), assignee_id: this.personFilter() }, true); }
}
