import { DOCUMENT } from '@angular/common';
import { Component, computed, ElementRef, inject, signal, viewChild } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { NavigationEnd, Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { filter } from 'rxjs';
import { Appearance } from '../core/appearance';
import { Auth } from '../core/auth';
import { Branding } from '../core/branding';
import { ConnectionsHealth } from '../core/connections';
import { LocaleService, type Locale } from '../core/locale';
import { ROOT_NAV, staffNav, type NavItem } from '../core/navigation';
import { PeopleApi } from '../core/people';
import { TRANSLATIONS } from '../../i18n/catalog';
import { AiDock } from './ai-dock';
import { Icon } from './icon';
import { RoleBadge } from './role-badge';
import { DOTS, UI } from './ui';
import { UserLabel } from './user-label';
import { CONNECTION_TONES } from './tone-badge';

type Menu = 'language' | 'account' | null;

// Shared Atelier shell: Root gets the administration layout, every other role the store layout.
@Component({
  selector: 'crm-app-shell',
  imports: [RouterOutlet, RouterLink, RouterLinkActive, AiDock, Icon, RoleBadge, UserLabel],
  templateUrl: './app-shell.html',
  host: {
    class: 'isolate block min-h-svh overflow-x-hidden bg-zinc-50 text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100',
    // Root and Administrator use translucent glass surfaces over their background image.
    '[class.crm-glass]': 'isRoot() || isAdministrator()',
    '(document:click)': 'menu.set(null)',
    '(document:keydown.escape)': 'escape()',
  },
})
export class AppShell {
  private readonly document = inject(DOCUMENT);
  private readonly router = inject(Router);
  private readonly people = inject(PeopleApi);
  protected readonly ui = UI;
  protected readonly dots = DOTS;
  protected readonly connectionTones = CONNECTION_TONES;
  protected readonly appearance = inject(Appearance);
  protected readonly auth = inject(Auth);
  protected readonly branding = inject(Branding);
  protected readonly locale = inject(LocaleService);
  protected readonly connections = inject(ConnectionsHealth);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  protected readonly common = computed(() => TRANSLATIONS[this.locale.language()].common);
  protected readonly rootCopy = computed(() => TRANSLATIONS[this.locale.language()].root);
  protected readonly isRoot = this.auth.isRoot;
  protected readonly isAdministrator = computed(() => !this.isRoot() && this.auth.primaryRole() === 'administrator');
  protected readonly groups = computed(() => this.isRoot() ? ROOT_NAV : staffNav(this.auth.primaryRole()));
  protected readonly teamName = computed(() => {
    const team = this.auth.user()?.teams[0];
    return team ? team.name[this.locale.language()] || team.name.uk : '';
  });
  protected readonly attention = computed(() => this.connections.items().filter(item => item.state === 'partial' || item.state === 'rejected').length);
  protected readonly counts = signal<Record<'users' | 'requests', number | null>>({ users: null, requests: null });
  protected readonly sidebarOpen = signal(false);
  protected readonly menu = signal<Menu>(null);
  protected readonly loggingOut = signal(false);
  protected readonly logoutError = signal(false);
  protected readonly logoFailed = signal(false);
  private readonly menuButton = viewChild<ElementRef<HTMLButtonElement>>('menuButton');
  private readonly sidebar = viewChild<ElementRef<HTMLElement>>('sidebar');

  constructor() {
    this.router.events.pipe(filter(event => event instanceof NavigationEnd), takeUntilDestroyed()).subscribe(() => {
      this.sidebarOpen.set(false);
      this.menu.set(null);
      this.refreshCounts();
    });
    this.refreshCounts();
    if (this.isRoot()) void this.connections.load();
  }

  protected toggleMenu(menu: Menu, event: Event): void {
    event.stopPropagation();
    this.menu.update(current => current === menu ? null : menu);
  }

  protected openSidebar(): void {
    this.sidebarOpen.set(true);
    setTimeout(() => this.sidebar()?.nativeElement.focus());
  }

  protected closeSidebar(): void {
    if (!this.sidebarOpen()) return;
    this.sidebarOpen.set(false);
    this.menuButton()?.nativeElement.focus();
  }

  protected escape(): void {
    this.menu.set(null);
    this.closeSidebar();
  }

  protected setLanguage(code: Locale): void {
    this.locale.setLanguage(code);
    this.menu.set(null);
  }

  protected toggleTheme(): void {
    this.appearance.set(this.appearance.mode() === 'night' ? 'day' : 'night');
  }

  protected count(item: NavItem): number | null {
    return item.count ? this.counts()[item.count] : null;
  }

  protected focusMain(event: Event): void {
    event.preventDefault();
    this.document.getElementById('main')?.focus();
  }

  protected async logout(): Promise<void> {
    this.loggingOut.set(true);
    this.logoutError.set(false);
    try {
      await this.auth.logout();
      await this.router.navigateByUrl('/login');
    } catch {
      this.logoutError.set(true);
    } finally {
      this.loggingOut.set(false);
    }
  }

  private refreshCounts(): void {
    if (!this.isRoot()) return;
    this.people.requests('pending').subscribe({ next: data => this.counts.update(c => ({ ...c, requests: data.total })), error: () => undefined });
    this.people.users().subscribe({ next: data => this.counts.update(c => ({ ...c, users: data.total })), error: () => undefined });
  }
}
