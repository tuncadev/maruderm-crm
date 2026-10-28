import { Routes } from '@angular/router';
import { guestGuard, staffGuard } from './core/auth-guards';

export const routes: Routes = [
  {
    path: 'root',
    canActivate: [staffGuard('root')],
    loadComponent: () => import('./features/root/dashboard').then((m) => m.RootDashboard),
    children: [
      { path: '', pathMatch: 'full', loadComponent: () => import('./features/root/teams').then((m) => m.Teams) },
      { path: 'teams/:teamId', loadComponent: () => import('./features/root/team-details').then((m) => m.TeamDetails) },
    ],
  },
  { path: 'dashboard', canActivate: [staffGuard('administrator')], loadComponent: () => import('./features/administrator/dashboard').then(m => m.AdministratorDashboard) },
  { path: 'preview/root', pathMatch: 'full', redirectTo: 'root' },
  { path: 'preview/root/teams/:teamId', redirectTo: 'root/teams/:teamId' },
  { path: 'login', canActivate: [guestGuard], loadComponent: () => import('./features/auth/login').then((m) => m.Login) },
  { path: '', pathMatch: 'full', redirectTo: 'login' },
  { path: '**', redirectTo: 'login' },
];
