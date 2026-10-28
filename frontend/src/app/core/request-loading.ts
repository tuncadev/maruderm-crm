import { computed, inject, Injectable, signal } from '@angular/core';
import { type HttpInterceptorFn } from '@angular/common/http';
import { defer, finalize } from 'rxjs';

@Injectable({ providedIn: 'root' })
export class RequestLoading {
  private readonly pending = signal(0);
  readonly active = computed(() => this.pending() > 0);

  begin(): () => void {
    this.pending.update(count => count + 1);
    let finished = false;
    return () => {
      if (finished) return;
      finished = true;
      this.pending.update(count => count - 1);
    };
  }
}

export const requestLoadingInterceptor: HttpInterceptorFn = (request, next) => {
  const loading = inject(RequestLoading);
  return defer(() => {
    const finish = loading.begin();
    return defer(() => next(request)).pipe(finalize(finish));
  });
};
