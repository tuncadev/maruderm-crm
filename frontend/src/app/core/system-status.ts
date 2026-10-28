import { HttpClient } from '@angular/common/http';
import { inject, Injectable, signal } from '@angular/core';
import { timeout } from 'rxjs';

interface HealthResponse {
  status: 'ok';
  service: 'maruderm-crm';
}

@Injectable({ providedIn: 'root' })
export class SystemStatus {
  private readonly http = inject(HttpClient);
  readonly state = signal<'checking' | 'ready' | 'unavailable'>('checking');

  constructor() {
    this.http.get<HealthResponse>('/api/v1/health').pipe(timeout(5000)).subscribe({
      next: (response) => this.state.set(
        response.status === 'ok' && response.service === 'maruderm-crm' ? 'ready' : 'unavailable',
      ),
      error: () => this.state.set('unavailable'),
    });
  }
}
