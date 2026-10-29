import { Routes } from '@angular/router';
import { inject } from '@angular/core';
import { guestGuard, staffGuard, authenticatedGuard } from './core/auth-guards';
import { Auth } from './core/auth';

const shell = () => import('./shared/app-shell').then((m) => m.AppShell);
const samples = () => import('./features/store/sample-pages');
const orders = () => import('./features/store/orders').then(m => m.Orders);
// Store pages are Administrator-only in the staff workspace; the API also enforces this.
const administrator = () => inject(Auth).primaryRole() === 'administrator';

export const routes: Routes = [
  {
    path: 'root',
    canActivate: [staffGuard('root')],
    loadComponent: shell,
    children: [
      { path: '', pathMatch: 'full', loadComponent: () => import('./features/root/home').then(m => m.RootHome) },
      { path: 'orders', loadComponent: orders },
      { path: 'customers', loadComponent: () => samples().then(m => m.SampleCustomers) },
      { path: 'products', loadComponent: () => samples().then(m => m.SampleProducts) },
      { path: 'audit', loadComponent: () => samples().then(m => m.SampleAudit) },
      { path: 'integrations', loadComponent: () => import('./features/root/integrations-hub').then(m => m.IntegrationsHub) },
      { path: 'marketplace-integrations', loadComponent: () => import('./features/marketplaces/marketplaces').then(m => m.Marketplaces) },
      { path: 'marketplace-integrations/prom', loadComponent: () => import('./features/marketplaces/prom').then(m => m.PromSettings) },
      { path: 'ai-integrations', loadComponent: () => import('./features/ai/integrations').then(m => m.AiIntegrations) },
      { path: 'ai-integrations/openai', loadComponent: () => import('./features/ai/provider-pages').then(m => m.OpenAiSettings) },
      { path: 'ai-integrations/anthropic', loadComponent: () => import('./features/ai/provider-pages').then(m => m.AnthropicSettings) },
      { path: 'ai-integrations/gemini', loadComponent: () => import('./features/ai/provider-pages').then(m => m.GeminiSettings) },
      { path: 'teams', loadComponent: () => import('./features/root/teams').then(m => m.Teams) },
      { path: 'users', loadComponent: () => import('./features/people/users').then(m => m.Users) },
      { path: 'requests', loadComponent: () => import('./features/people/requests').then(m => m.Requests) },
      { path: 'teams/:teamId', loadComponent: () => import('./features/root/team-details').then((m) => m.TeamDetails) },
    ],
  },
  {
    path: 'profile',
    canActivate: [authenticatedGuard],
    loadComponent: shell,
    children: [{ path: '', loadComponent: () => import('./features/people/profile').then(m => m.Profile) }],
  },
  {
    path: 'dashboard',
    canActivate: [staffGuard('staff')],
    loadComponent: shell,
    children: [
      { path: '', pathMatch: 'full', canMatch: [administrator], loadComponent: () => import('./features/staff/overview').then(m => m.StaffOverview) },
      { path: '', pathMatch: 'full', loadComponent: () => import('./features/staff/team').then(m => m.StaffTeam) },
      { path: 'team', loadComponent: () => import('./features/staff/team').then(m => m.StaffTeam) },
      { path: 'orders', canMatch: [administrator], loadComponent: orders },
      { path: 'customers', canMatch: [administrator], loadComponent: () => samples().then(m => m.SampleCustomers) },
      { path: 'products', canMatch: [administrator], loadComponent: () => samples().then(m => m.SampleProducts) },
      { path: 'reports', canMatch: [administrator], loadComponent: () => samples().then(m => m.SampleReports) },
      { path: '**', redirectTo: '' },
    ],
  },
  { path: 'preview/root', pathMatch: 'full', redirectTo: 'root' },
  { path: 'preview/root/teams/:teamId', redirectTo: 'root/teams/:teamId' },
  { path: 'password/forgot', loadComponent: () => import('./features/auth/password').then(m => m.PasswordPage) },
  { path: 'password/set', loadComponent: () => import('./features/auth/password').then(m => m.PasswordPage) },
  { path: 'login', canActivate: [guestGuard], loadComponent: () => import('./features/auth/login').then((m) => m.Login) },
  { path: '', pathMatch: 'full', redirectTo: 'login' },
  { path: '**', redirectTo: 'login' },
];
