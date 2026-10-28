import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { Auth } from './auth';
import { STAFF_ROLES } from './roles';

export function staffGuard(role: 'root' | 'staff'): CanActivateFn {
  return async () => {
    const auth = inject(Auth);
    const router = inject(Router);
    try {
      const user = await auth.restore();
      if (!user) return router.parseUrl('/login');
      const permitted = role === 'root' ? auth.isRoot() : !auth.isRoot() && user.roles.some(role => STAFF_ROLES.some(known => known === role));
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

export const authenticatedGuard: CanActivateFn = async () => {
  const auth=inject(Auth);const router=inject(Router);
  try {return (await auth.restore())?true:router.parseUrl('/login');}catch{return router.parseUrl('/login');}
};
