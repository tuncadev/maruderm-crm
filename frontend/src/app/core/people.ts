import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { Auth, type StaffUser } from './auth';
import { LocaleService } from './locale';
import { TRANSLATIONS } from '../../i18n/catalog';

export interface UserDraft {
  name: string;
  username: string;
  email: string;
  phone: string;
  locale: string;
  timezone: string;
  team_ids: number[];
  password: string;
  password_confirmation: string;
  current_password: string;
}
export interface AccountRequest {
  id: number;
  kind: 'removal' | 'create_user';
  reason: string;
  status: 'pending' | 'approved' | 'rejected';
  payload: UserDraft | null;
  requester?: { name: string; username: string; roles: string[] };
  requestedRoles?: string[];
  review_note: string | null;
  passwordLink?: string;
}
export type AccountAction = 'activate' | 'block' | 'disable' | 'remove';

@Injectable({ providedIn: 'root' })
export class PeopleApi {
  private readonly http = inject(HttpClient);
  private readonly auth = inject(Auth);
  private readonly router = inject(Router);
  private readonly locale = inject(LocaleService);
  draft(user?: StaffUser): UserDraft {
    return {
      name: user?.name || '',
      username: user?.username || '',
      email: user?.email || '',
      phone: user?.phone || '',
      locale: user?.locale || this.locale.language(),
      timezone: user?.timezone || 'Europe/Kyiv',
      team_ids: user?.teams?.map((t) => t.id) || [],
      password: '',
      password_confirmation: '',
      current_password: '',
    };
  }
  users(search = '', page = 1) {
    return this.http
      .get<{ users: StaffUser[]; page: number; lastPage: number; total: number }>('/api/v1/users', {
        params: { search, page },
      })
      .pipe(catchError((e) => this.fail(e)));
  }
  user(id: number) {
    return this.http.get<StaffUser>('/api/v1/users/' + id).pipe(catchError((e) => this.fail(e)));
  }
  saveUser(draft: UserDraft, id?: number) {
    const { current_password, password, password_confirmation, ...data } = draft;
    return (
      id
        ? this.http.put<StaffUser>('/api/v1/users/' + id, data)
        : this.http.post<StaffUser>('/api/v1/users', data)
    ).pipe(catchError((e) => this.fail(e)));
  }
  status(id: number, action: AccountAction, reason: string) {
    return this.http
      .post<StaffUser>('/api/v1/users/' + id + '/status', { action, reason })
      .pipe(catchError((e) => this.fail(e)));
  }
  sendPasswordLink(id: number) {
    return this.http.post('/api/v1/users/' + id + '/password-link', {}).pipe(catchError((e) => this.fail(e)));
  }
  profile(draft: UserDraft) {
    const { team_ids, ...data } = draft;
    return this.http.put<StaffUser>('/api/v1/profile', data).pipe(catchError((e) => this.fail(e)));
  }
  avatar(file: File) {
    const body = new FormData();
    body.append('avatar', file);
    return this.http
      .post<StaffUser>('/api/v1/profile/avatar', body)
      .pipe(catchError((e) => this.fail(e)));
  }
  removeAvatar() {
    return this.http
      .delete<StaffUser>('/api/v1/profile/avatar')
      .pipe(catchError((e) => this.fail(e)));
  }
  mine() {
    return this.http
      .get<AccountRequest[]>('/api/v1/my-requests')
      .pipe(catchError((e) => this.fail(e)));
  }
  requestTeams() {
    return this.http
      .get<StaffUser['teams']>('/api/v1/request-teams')
      .pipe(catchError((e) => this.fail(e)));
  }
  request(kind: 'removal' | 'create_user', reason: string, draft?: UserDraft) {
    const data = draft
      ? {
          name: draft.name,
          username: draft.username,
          email: draft.email,
          phone: draft.phone,
          locale: draft.locale,
          timezone: draft.timezone,
          team_ids: draft.team_ids,
        }
      : {};
    return this.http
      .post<AccountRequest>('/api/v1/staff-requests', { ...data, kind, reason })
      .pipe(catchError((e) => this.fail(e)));
  }
  requests(status = 'pending', page = 1) {
    return this.http
      .get<{ requests: AccountRequest[]; page: number; lastPage: number; total: number }>(
        '/api/v1/staff-requests',
        { params: { status, page } },
      )
      .pipe(catchError((e) => this.fail(e)));
  }
  review(
    id: number,
    decision: 'approve' | 'reject',
    review_note: string,
  ) {
    return this.http
      .post<AccountRequest>('/api/v1/staff-requests/' + id + '/review', {
        decision,
        review_note,
      })
      .pipe(catchError((e) => this.fail(e)));
  }
  error(error: unknown): string {
    const c = TRANSLATIONS[this.locale.language()].users;
    if (error instanceof HttpErrorResponse) {
      if (error.status === 403) return c.forbidden;
      if (error.status === 429) return c.tooManyRequests;
      const messages = Object.values(error.error?.errors || {}).flat() as string[];
      for (const m of messages) {
        if (m in c.errors) return c.errors[m as keyof typeof c.errors];
      }
      if (error.status === 422) return c.invalidData;
    }
    return c.failure;
  }
  private fail(error: HttpErrorResponse) {
    if (error.status === 401) {
      this.auth.clear();
      void this.router.navigateByUrl('/login');
    }
    return throwError(() => error);
  }
}
