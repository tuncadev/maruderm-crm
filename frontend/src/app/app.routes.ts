import { Routes } from '@angular/router';
import { inject } from '@angular/core';
import { guestGuard, staffGuard, authenticatedGuard } from './core/auth-guards';
import { Auth } from './core/auth';

const shell = () => import('./shared/app-shell').then((m) => m.AppShell);
const samples = () => import('./features/store/sample-pages');
const orders = () => import('./features/store/orders').then(m => m.Orders);
const customers = () => import('./features/store/customers').then(m => m.Customers);
const products = () => import('./features/store/products').then(m => m.Products);
const websiteTracking = () => import('./features/staff/website-tracking').then(m => m.WebsiteTracking);
// Store pages are Administrator-only in the staff workspace; the API also enforces this.
// canMatch runs before the parent's staffGuard, so on a fresh load or refresh the session must be restored first.
const administrator = async () => {
  const auth = inject(Auth);
  try { await auth.restore(); } catch { return false; }
  return auth.primaryRole() === 'administrator';
};

export const routes: Routes = [
  {
    path: 'root',
    canActivate: [staffGuard('root')],
    loadComponent: shell,
    children: [
      { path: '', pathMatch: 'full', loadComponent: () => import('./features/root/home').then(m => m.RootHome) },
      { path: 'tasks/new', data: { create: true }, loadComponent: () => import('./features/tasks/tasks').then(m => m.Tasks) },
      { path: 'tasks', loadComponent: () => import('./features/tasks/tasks').then(m => m.Tasks) },
      { path: 'orders', loadComponent: orders },
      { path: 'customers', loadComponent: customers },
      { path: 'products', loadComponent: products },
      { path: 'website-tracking', loadComponent: websiteTracking },
      { path: 'audit', loadComponent: () => import('./features/root/audit').then(m => m.Audit) },
      { path: 'integrations', loadComponent: () => import('./features/root/integrations-hub').then(m => m.IntegrationsHub) },
      { path: 'integrations/woocommerce', loadComponent: () => import('./features/root/woocommerce').then(m => m.WooCommerceSettings) },
      { path: 'integrations/meest', loadComponent: () => import('./features/root/service-integration').then(m => m.MeestSettings) },
      { path: 'integrations/ukrposhta', loadComponent: () => import('./features/root/service-integration').then(m => m.UkrposhtaSettings) },
      { path: 'integrations/checkbox', loadComponent: () => import('./features/root/service-integration').then(m => m.CheckboxSettings) },
      { path: 'integrations/vchasno', loadComponent: () => import('./features/root/service-integration').then(m => m.VchasnoSettings) },
      { path: 'integrations/turbosms', loadComponent: () => import('./features/root/service-integration').then(m => m.TurboSmsSettings) },
      { path: 'integrations/nova-poshta', loadComponent: () => import('./features/root/nova-poshta').then(m => m.NovaPoshtaSettings) },
      { path: 'marketplace-integrations', loadComponent: () => import('./features/marketplaces/marketplaces').then(m => m.Marketplaces) },
      { path: 'marketplace-integrations/rozetka', loadComponent: () => import('./features/marketplaces/rozetka').then(m => m.RozetkaSettings) },
      { path: 'marketplace-integrations/eva', loadComponent: () => import('./features/marketplaces/key-marketplace').then(m => m.EvaSettings) },
      { path: 'marketplace-integrations/kasta', loadComponent: () => import('./features/marketplaces/key-marketplace').then(m => m.KastaSettings) },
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
      { path: 'tasks/new', data: { create: true }, loadComponent: () => import('./features/tasks/tasks').then(m => m.Tasks) },
      { path: 'tasks', loadComponent: () => import('./features/tasks/tasks').then(m => m.Tasks) },
      { path: 'orders', canMatch: [administrator], loadComponent: orders },
      { path: 'customers', canMatch: [administrator], loadComponent: customers },
      { path: 'products', canMatch: [administrator], loadComponent: products },
      { path: 'reports', canMatch: [administrator], loadComponent: () => import('./features/staff/reports').then(m => m.StaffReports) },
      { path: 'website-tracking', canMatch: [administrator], loadComponent: websiteTracking },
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
