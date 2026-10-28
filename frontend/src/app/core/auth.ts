import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { computed, inject, Injectable, signal } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { STAFF_ROLES } from './roles';

export interface StaffUser {
  id: number;
  name: string;
  username: string;
  email: string;
  locale: string;
  roles: string[];
}

@Injectable({ providedIn: 'root' })
export class Auth {
  private readonly http = inject(HttpClient);
  private restoration?: Promise<StaffUser | null>;
  readonly user = signal<StaffUser | null>(null);
  readonly primaryRole = computed(() => STAFF_ROLES.find(role => this.user()?.roles.includes(role)) || 'viewer');
  readonly isRoot = computed(() => this.user()?.roles.includes('root') ?? false);
  readonly home = computed(() => this.isRoot() ? '/root' : '/dashboard');
  readonly initials = computed(() => (this.user()?.name || this.user()?.username || '')
    .trim().split(/\s+/).slice(0, 2).map(part => Array.from(part)[0] || '').join('').toUpperCase());

  restore(): Promise<StaffUser | null> {
    if (!this.restoration) {
      this.restoration = firstValueFrom(this.http.get<StaffUser>('/api/v1/auth/user')).then(user => {
        this.user.set(user);
        return user;
      }).catch((error: HttpErrorResponse) => {
        this.user.set(null);
        this.restoration = undefined;
        if (error.status === 401) return null;
        throw error;
      });
    }
    return this.restoration;
  }

  async login(identity: string, password: string, remember: boolean): Promise<void> {
    await firstValueFrom(this.http.get('/api/v1/auth/csrf'));
    const user = await firstValueFrom(this.http.post<StaffUser>('/api/v1/auth/login', { identity, password, remember }));
    this.user.set(user);
    this.restoration = Promise.resolve(user);
  }

  async logout(): Promise<void> {
    try {
      await firstValueFrom(this.http.get('/api/v1/auth/csrf'));
      await firstValueFrom(this.http.post('/api/v1/auth/logout', {}));
    } catch (error) {
      if (!(error instanceof HttpErrorResponse) || error.status !== 401) throw error;
    }
    this.clear();
  }

  clear(): void {
    this.user.set(null);
    this.restoration = undefined;
  }
}
