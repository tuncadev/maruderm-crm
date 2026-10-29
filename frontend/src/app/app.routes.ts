import { Routes } from '@angular/router';
import { guestGuard, staffGuard, authenticatedGuard } from './core/auth-guards';

export const routes: Routes = [
  {
    path: 'root',
    canActivate: [staffGuard('root')],
    loadComponent: () => import('./features/root/dashboard').then((m) => m.RootDashboard),
    children: [
      { path: 'marketplace-integrations', loadComponent: () => import('./features/marketplaces/marketplaces').then(m => m.Marketplaces) },
      { path: 'marketplace-integrations/prom', loadComponent: () => import('./features/marketplaces/prom').then(m => m.PromSettings) },
      { path: 'ai-integrations', loadComponent: () => import('./features/ai/integrations').then(m => m.AiIntegrations) },
      { path: 'ai-integrations/openai', loadComponent: () => import('./features/ai/provider-pages').then(m => m.OpenAiSettings) },
      { path: 'ai-integrations/anthropic', loadComponent: () => import('./features/ai/provider-pages').then(m => m.AnthropicSettings) },
      { path: 'ai-integrations/gemini', loadComponent: () => import('./features/ai/provider-pages').then(m => m.GeminiSettings) },
      { path: '', pathMatch: 'full', redirectTo: 'teams' },
      { path: 'teams', loadComponent: () => import('./features/root/teams').then(m => m.Teams) },
      { path: 'users', loadComponent: () => import('./features/people/users').then(m => m.Users) },
      { path: 'requests', loadComponent: () => import('./features/people/requests').then(m => m.Requests) },
      { path: 'teams/:teamId', loadComponent: () => import('./features/root/team-details').then((m) => m.TeamDetails) },
    ],
  },
  { path: 'profile', canActivate: [authenticatedGuard], loadComponent: () => import('./features/people/profile').then(m => m.Profile) },
  { path: 'dashboard', canActivate: [staffGuard('staff')], loadComponent: () => import('./features/staff/dashboard').then(m => m.StaffDashboard) },
  { path: 'preview/root', pathMatch: 'full', redirectTo: 'root' },
  { path: 'preview/root/teams/:teamId', redirectTo: 'root/teams/:teamId' },
  { path: 'password/forgot', loadComponent: () => import('./features/auth/password').then(m => m.PasswordPage) },
  { path: 'password/set', loadComponent: () => import('./features/auth/password').then(m => m.PasswordPage) },
  { path: 'login', canActivate: [guestGuard], loadComponent: () => import('./features/auth/login').then((m) => m.Login) },
  { path: '', pathMatch: 'full', redirectTo: 'login' },
  { path: '**', redirectTo: 'login' },
];
