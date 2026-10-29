import { DOCUMENT } from '@angular/common';
import { Component, computed, effect, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { MarketplacesApi, type PromProfile } from '../../core/marketplaces';
import { LocaleService } from '../../core/locale';
import { TRANSLATIONS } from '../../../i18n/catalog';

@Component({selector:'crm-marketplaces',imports:[RouterLink],styleUrl:'./marketplaces.css',template:`
  <div class="prom-surface"><div class="page-heading"><h1>{{copy().title}}</h1><p>{{copy().intro}}</p></div>
  @if(error()){<p class="feedback error" role="alert">{{copy().loadError}}</p><button class="secondary" (click)="load()">{{copy().retry}}</button>}
  @if(loading()){<p role="status">{{copy().loading}}</p>}
  @if(data();as profile){<a class="market-card" routerLink="/root/marketplace-integrations/prom"><div class="card-top"><span class="logo-frame"><img src="/assets/marketplaces/prom.svg" alt="Prom.ua" width="132" height="38"></span><span class="status">{{copy().connectivityOnly}}</span></div><h2>Prom.ua</h2><p>{{copy().promIntro}}</p><div class="card-facts"><span>{{copy().accounts}}: <strong>{{profile.connections.length}}</strong></span><span>{{copy().connected}}: <strong>{{connected()}}</strong></span><span>{{copy().approvedResources}}: <strong>{{approved()}}</strong></span></div><span class="card-action">{{copy().openProm}} <span aria-hidden="true">→</span></span></a>}
  <p class="scope-note">{{copy().phaseNote}}</p></div>`})
export class Marketplaces {
  private readonly api=inject(MarketplacesApi);private readonly locale=inject(LocaleService);
  protected readonly copy=computed(()=>TRANSLATIONS[this.locale.language()].marketplace);
  protected readonly data=signal<PromProfile|null>(null);protected readonly loading=signal(true);protected readonly error=signal(false);
  protected readonly connected=computed(()=>this.data()?.connections.filter(i=>i.status==='connected').length||0);
  protected readonly approved=computed(()=>this.data()?.resources.filter(i=>i.status==='approved').length||0);
  constructor(){const document=inject(DOCUMENT);effect(()=>{document.title=this.copy().title+' | CRM';});this.load();}
  protected load(){this.loading.set(true);this.error.set(false);this.api.get().subscribe({next:d=>{this.data.set(d);this.loading.set(false);},error:()=>{this.error.set(true);this.loading.set(false);}});}
}
