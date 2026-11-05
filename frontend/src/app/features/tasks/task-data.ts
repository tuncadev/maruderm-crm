import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { effect, inject, Injectable, signal } from '@angular/core';
import { Router } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { Auth } from '../../core/auth';
import type { CreateTask, TaskCard, TaskFilter, TaskOrder, TaskPerson } from './task-model';

interface TaskPage { tasks: TaskCard[]; page: number; lastPage: number; total: number; }
@Injectable({ providedIn: 'root' })
export class TaskData {
  private readonly auth = inject(Auth);
  private readonly http = inject(HttpClient);
  private readonly router = inject(Router);
  private owner = this.auth.user()?.id;
  private generation = 0;
  private filter: TaskFilter = { scope: 'all', search: '', assignee_id: '' };
  readonly tasks = signal<TaskCard[]>([]);
  readonly people = signal<TaskPerson[]>([]);
  readonly selected = signal<TaskCard | null>(null);
  readonly orderDraft = signal<TaskOrder | null>(null);
  readonly loading = signal(false);
  readonly detailLoading = signal(false);
  readonly busy = signal(false);
  readonly error = signal('');
  readonly page = signal(0);
  readonly lastPage = signal(1);
  readonly total = signal(0);
  private detailRequest = 0;
  constructor() {
    effect(() => {
      const owner = this.auth.user()?.id;
      if (owner === this.owner) return;
      this.owner = owner; this.generation++; this.detailRequest++;
      this.tasks.set([]); this.people.set([]); this.selected.set(null); this.orderDraft.set(null);
      this.loading.set(false); this.detailLoading.set(false); this.busy.set(false); this.error.set('');
    });
  }
  private async request<T>(promise: Promise<T>): Promise<T> {
    try { return await promise; }
    catch (error) {
      if (error instanceof HttpErrorResponse && error.status === 401) { this.auth.clear(); void this.router.navigateByUrl('/login'); }
      throw error;
    }
  }
  async loadPeople(): Promise<void> {
    const owner = this.owner;
    try {
      const people = await this.request(firstValueFrom(this.http.get<TaskPerson[]>('/api/v1/task-people')));
      if (owner === this.owner) this.people.set(people);
    } catch { if (owner === this.owner) this.error.set('loadError'); }
  }
  async load(filter: TaskFilter, append = false): Promise<void> {
    const generation = ++this.generation;
    this.filter = filter; this.loading.set(true); this.error.set('');
    if (!append) { this.tasks.set([]); this.page.set(0); }
    try {
      const page = await this.request(firstValueFrom(this.http.get<TaskPage>('/api/v1/tasks', { params: { ...filter, page: append ? this.page() + 1 : 1 } })));
      if (generation !== this.generation) return;
      this.tasks.update(tasks => append ? [...tasks, ...page.tasks.filter(t => !tasks.some(old => old.id === t.id))] : page.tasks);
      this.page.set(page.page); this.lastPage.set(page.lastPage); this.total.set(page.total);
      if (!append) {
        const id = this.selected()?.id;
        if (id && page.tasks.some(t => t.id === id)) void this.select(id);
        else if (page.tasks[0]) void this.select(page.tasks[0].id);
        else this.selected.set(null);
      }
    } catch { if (generation === this.generation) this.error.set('loadError'); }
    finally { if (generation === this.generation) this.loading.set(false); }
  }
  async select(id: number, earlier = false): Promise<void> {
    const request = ++this.detailRequest;
    const owner = this.owner;
    this.detailLoading.set(true); this.error.set('');
    if (!earlier && this.selected()?.id !== id) this.selected.set(null);
    try {
      const before = earlier ? this.selected()?.events[0]?.id : undefined;
      const task = await this.request(firstValueFrom(this.http.get<TaskCard>(`/api/v1/tasks/${id}`, { params: before ? { before } : {} })));
      if (request !== this.detailRequest || owner !== this.owner) return;
      if (earlier) {
        task.events = [...task.events, ...(this.selected()?.events || [])];
        task.people = [...new Map([...(this.selected()?.people || []), ...task.people].map(person => [person.id, person])).values()];
      }
      this.accept(task);
    } catch (error) {
      if (request !== this.detailRequest || owner !== this.owner) return;
      this.error.set('loadError');
      if (error instanceof HttpErrorResponse && [403, 404].includes(error.status)) { this.selected.set(null); this.tasks.update(tasks => tasks.filter(t => t.id !== id)); }
    } finally { if (request === this.detailRequest) this.detailLoading.set(false); }
  }
  async create(data: CreateTask): Promise<boolean> {
    return this.mutate(() => firstValueFrom(this.http.post<TaskCard>('/api/v1/tasks', data)));
  }
  async update(task: TaskCard, data: { assignee_id?: number; state?: string; handoff_note?: string }): Promise<boolean> {
    return this.mutate(() => firstValueFrom(this.http.patch<TaskCard>(`/api/v1/tasks/${task.id}`, { version: task.version, ...data })));
  }
  async follow(task: TaskCard, following: boolean): Promise<boolean> {
    const success = await this.mutate(() => firstValueFrom(this.http.put<TaskCard>(`/api/v1/tasks/${task.id}/follow`, { version: task.version, following })));
    if (success) void this.load(this.filter);
    return success;
  }
  async comment(task: TaskCard, text: string, key: string): Promise<boolean> {
    return this.mutate(() => firstValueFrom(this.http.post<TaskCard>(`/api/v1/tasks/${task.id}/comments`, { version: task.version, text, request_key: key })));
  }
  private accept(task: TaskCard): void {
    this.selected.set(task);
    this.tasks.update(tasks => tasks.map(t => t.id === task.id ? task : t));
  }
  private async mutate(action: () => Promise<TaskCard>): Promise<boolean> {
    if (this.busy()) return false;
    const owner = this.owner;
    this.detailRequest++; this.detailLoading.set(false);
    this.busy.set(true); this.error.set('');
    try {
      const task = await this.request(action());
      if (owner !== this.owner) return false;
      this.accept(task); return true;
    } catch (error) {
      if (owner !== this.owner) return false;
      const status = error instanceof HttpErrorResponse ? error.status : 0;
      if (status === 409) {
        const id = this.selected()?.id;
        if (id) await this.select(id);
        this.error.set('conflictError');
      } else {
        const message = status === 422 ? 'validationError' : status === 403 || status === 404 ? 'accessError' : 'saveError';
        const id = this.selected()?.id;
        if (id && status !== 401) await this.select(id);
        this.error.set(message);
      }
      return false;
    } finally { if (owner === this.owner) this.busy.set(false); }
  }
}
