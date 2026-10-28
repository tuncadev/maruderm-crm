import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { Auth } from './auth';
import { LocaleService, type Locale } from './locale';
import { TRANSLATIONS } from '../../i18n/catalog';

export interface TeamMember {
  id: number;
  name: string;
  username: string;
  roles: string[];
  email: string;
  status: 'active' | 'disabled' | 'invited' | 'blocked';
  avatarUrl?: string | null;
}
export interface CrmTeam {
  id: number;
  slug: string;
  name: Record<Locale, string>;
  description: Record<Locale, string>;
  roles: string[];
  membersCount: number;
  members?: TeamMember[];
}

@Injectable({ providedIn: 'root' })
export class TeamApi {
  private readonly http = inject(HttpClient);
  private readonly auth = inject(Auth);
  private readonly router = inject(Router);
  private readonly locale = inject(LocaleService);

  list() { return this.http.get<CrmTeam[]>('/api/v1/teams').pipe(catchError(error => this.fail(error))); }
  mine() { return this.http.get<CrmTeam[]>('/api/v1/my-teams').pipe(catchError(error => this.fail(error))); }
  get(slug: string) { return this.http.get<CrmTeam>('/api/v1/teams/' + encodeURIComponent(slug)).pipe(catchError(error => this.fail(error))); }
  text(value: Record<Locale, string>): string { return value[this.locale.language()] || value.uk; }
  role(value: string): string {
    const copy = TRANSLATIONS[this.locale.language()].root;
    return copy.roleLabels[value as keyof typeof copy.roleLabels] || value;
  }
  private fail(error: HttpErrorResponse) {
    if (error.status === 401) {
      this.auth.clear();
      void this.router.navigateByUrl('/login');
    }
    return throwError(() => error);
  }
}
