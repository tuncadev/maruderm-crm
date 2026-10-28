import { HttpClient } from '@angular/common/http';
import { computed, inject, Injectable, signal } from '@angular/core';
import { timeout } from 'rxjs';

interface SiteBranding {
  name: string;
  logoUrl: string | null;
}

@Injectable({ providedIn: 'root' })
export class Branding {
  readonly data = signal<SiteBranding | null>(null);
  readonly name = computed(() => this.data()?.name || 'CRM');

  constructor() {
    inject(HttpClient).get<SiteBranding>('/api/v1/branding').pipe(timeout(10000)).subscribe({
      next: (branding) => this.data.set(branding),
      error: () => this.data.set(null),
    });
  }
}
