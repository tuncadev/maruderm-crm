import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { Auth } from './auth';

export function staffGuard(role: 'root' | 'administrator'): CanActivateFn {
  return async () => {
    const auth = inject(Auth);
    const router = inject(Router);
    try {
      const user = await auth.restore();
      if (!user) return router.parseUrl('/login');
      const permitted = role === 'root' ? auth.isRoot() : !auth.isRoot() && user.roles.includes('administrator');
      return permitted || router.parseUrl(auth.home());
    } catch {
      return router.parseUrl('/login');
    }
  };
}

export const guestGuard: CanActivateFn = async () => {
  const auth = inject(Auth);
  const router = inject(Router);
  try {
    return (await auth.restore()) ? router.parseUrl(auth.home()) : true;
  } catch {
    return true;
  }
};
