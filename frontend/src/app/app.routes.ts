import { Routes } from '@angular/router';

export const routes: Routes = [
  { path: 'preview/root', loadComponent: () => import('./features/root/dashboard').then((m) => m.RootDashboard) },
  { path: 'login', loadComponent: () => import('./features/auth/login').then((m) => m.Login) },
  { path: '', pathMatch: 'full', redirectTo: 'login' },
  { path: '**', redirectTo: 'login' },
];
