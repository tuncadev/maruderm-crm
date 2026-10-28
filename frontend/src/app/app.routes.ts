import { Routes } from '@angular/router';

export const routes: Routes = [
  {
    path: 'preview/root',
    loadComponent: () => import('./features/root/dashboard').then((m) => m.RootDashboard),
    children: [
      { path: '', pathMatch: 'full', loadComponent: () => import('./features/root/teams').then((m) => m.Teams) },
      { path: 'teams/:teamId', loadComponent: () => import('./features/root/team-details').then((m) => m.TeamDetails) },
    ],
  },
  { path: 'login', loadComponent: () => import('./features/auth/login').then((m) => m.Login) },
  { path: '', pathMatch: 'full', redirectTo: 'login' },
  { path: '**', redirectTo: 'login' },
];
