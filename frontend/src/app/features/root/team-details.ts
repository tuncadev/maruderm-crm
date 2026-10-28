import { AvatarBackground } from '../../shared/avatar-background';
import { UserLabel } from '../../shared/user-label';
import { RoleBadge } from '../../shared/role-badge';
import { DOCUMENT } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, effect, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { catchError, of, switchMap, tap } from 'rxjs';
import { Auth } from '../../core/auth';
import { Branding } from '../../core/branding';
import { LocaleService } from '../../core/locale';
import { TeamApi, type CrmTeam } from '../../core/teams';
import { Icon } from '../../shared/icon';
import { TRANSLATIONS } from '../../../i18n/catalog';

@Component({ selector: 'crm-team-details', imports: [AvatarBackground, UserLabel, RoleBadge, Icon, RouterLink], templateUrl: './team-details.html', styleUrl: './root-content.css' })
export class TeamDetails {
  private readonly locale = inject(LocaleService);
  protected readonly auth = inject(Auth);
  protected readonly userCopy = computed(() => TRANSLATIONS[this.locale.language()].users);
  protected readonly api = inject(TeamApi);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].root);
  protected readonly team = signal<CrmTeam | null>(null);
  protected readonly loading = signal(true);
  protected readonly failed = signal(false);
  protected readonly missing = signal(false);

  constructor() {
    const document = inject(DOCUMENT);
    const branding = inject(Branding);
    inject(ActivatedRoute).paramMap.pipe(
      tap(() => { this.loading.set(true); this.failed.set(false); this.missing.set(false); this.team.set(null); }),
      switchMap(params => this.api.get(params.get('teamId') || '').pipe(catchError((error: HttpErrorResponse) => {
        this.missing.set(error.status === 404);
        this.failed.set(error.status !== 404);
        return of(null);
      }))),
      takeUntilDestroyed(),
    ).subscribe(team => { this.team.set(team); this.loading.set(false); });
    effect(() => {
      const team = this.team();
      document.title = `${team ? this.api.text(team.name) : this.copy().teams} | ${branding.name()} CRM`;
    });
  }
}
