import { inject, Injectable, signal } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { AiIntegrationsApi, type AiIntegration, type AiProvider } from './ai-integrations';
import { MarketplacesApi, type PromProfile } from './marketplaces';
import { KeyMarketplacesApi, type KeyMarketplaceIntegration } from './key-marketplaces';
import { RozetkaApi, type RozetkaIntegration } from './rozetka';
import { ShippingApi, type NovaPoshtaIntegration } from './shipping';
import { StoreApi, type StoreIntegration } from './store';

export type ConnectionKey = 'woocommerce' | 'prom' | 'rozetka' | 'kasta' | 'eva' | 'nova_poshta' | AiProvider;
export type ConnectionState = 'connected' | 'partial' | 'untested' | 'disabled' | 'rejected' | 'server';
export interface ConnectionHealth {
  key: ConnectionKey;
  name: string;
  kind: 'store' | 'marketplace' | 'shipping' | 'ai';
  state: ConnectionState;
  route: string;
}

// Summarises the existing Root-only integration reads for the shell and dashboard.
@Injectable({ providedIn: 'root' })
export class ConnectionsHealth {
  private readonly ai = inject(AiIntegrationsApi);
  private readonly prom = inject(MarketplacesApi);
  private readonly store = inject(StoreApi);
  private readonly shipping = inject(ShippingApi);
  private readonly rozetka = inject(RozetkaApi);
  private readonly keyed = inject(KeyMarketplacesApi);
  readonly items = signal<ConnectionHealth[]>([]);
  readonly failed = signal(false);
  /** Bumped after every reload so views built on stored connection tests (sidebar cards) refresh without a page reload. */
  readonly revision = signal(0);
  private loading?: Promise<void>;

  load(): Promise<void> {
    this.loading ??= Promise.allSettled([firstValueFrom(this.ai.list()), firstValueFrom(this.prom.get()), firstValueFrom(this.store.settings()), firstValueFrom(this.shipping.settings()), firstValueFrom(this.rozetka.settings()), firstValueFrom(this.keyed.settings('eva')), firstValueFrom(this.keyed.settings('kasta'))]).then(([ai, prom, store, shipping, rozetka, eva, kasta]) => {
      this.failed.set([ai, prom, store, shipping, rozetka, eva, kasta].some(result => result.status === 'rejected'));
      this.items.set([
        ...(store.status === 'fulfilled' ? [this.fromStore(store.value)] : []),
        ...(prom.status === 'fulfilled' ? [this.fromProm(prom.value)] : []),
        ...(rozetka.status === 'fulfilled' ? [this.fromRozetka(rozetka.value)] : []),
        ...(kasta.status === 'fulfilled' ? [this.fromKeyed(kasta.value, 'Kasta')] : []),
        ...(eva.status === 'fulfilled' ? [this.fromKeyed(eva.value, 'EVA')] : []),
        ...(shipping.status === 'fulfilled' ? [this.fromShipping(shipping.value)] : []),
        ...(ai.status === 'fulfilled' ? ai.value.map(item => this.fromAi(item)) : []),
      ]);
    }).finally(() => { this.loading = undefined; this.revision.update(value => value + 1); });
    return this.loading;
  }

  private fromAi(item: AiIntegration): ConnectionHealth {
    const state: ConnectionState = !item.hasKey ? 'disabled'
      : item.testStatus === 'verified' ? (item.enabled ? 'connected' : 'disabled')
      : item.testStatus === 'untested' ? 'untested'
      : item.testStatus === 'rate_limited' || item.testStatus === 'unavailable' ? 'partial' : 'rejected';
    return { key: item.provider, name: item.name, kind: 'ai', state, route: `/root/ai-integrations/${item.provider}` };
  }

  private fromStore(item: StoreIntegration): ConnectionHealth {
    const state: ConnectionState = item.source === 'none' ? 'disabled'
      : item.status === 'connected' ? 'connected' : item.status === 'partial' ? 'partial'
      : item.status === 'not_tested' ? (item.source === 'environment' ? 'server' : 'untested') : 'rejected';
    return { key: 'woocommerce', name: 'WooCommerce', kind: 'store', state, route: '/root/integrations/woocommerce' };
  }

  private fromShipping(item: NovaPoshtaIntegration): ConnectionHealth {
    const state: ConnectionState = !item.hasKey ? 'disabled'
      : item.status === 'connected' ? 'connected' : item.status === 'partial' ? 'partial'
      : item.status === 'not_tested' ? 'untested' : 'rejected';
    return { key: 'nova_poshta', name: 'Nova Poshta', kind: 'shipping', state, route: '/root/integrations/nova-poshta' };
  }

  private fromRozetka(item: RozetkaIntegration): ConnectionHealth {
    const state: ConnectionState = !item.username || !item.hasPassword ? 'disabled'
      : item.status === 'connected' ? 'connected' : item.status === 'partial' ? 'partial'
      : item.status === 'not_tested' ? 'untested' : 'rejected';
    return { key: 'rozetka', name: 'Rozetka', kind: 'marketplace', state, route: '/root/marketplace-integrations/rozetka' };
  }

  private fromKeyed(item: KeyMarketplaceIntegration, name: string): ConnectionHealth {
    const state: ConnectionState = !item.hasSecret || (item.usesUsername && !item.username) ? 'disabled'
      : item.status === 'connected' ? 'connected' : item.status === 'partial' ? 'partial'
      : item.status === 'not_tested' ? 'untested' : 'rejected';
    return { key: item.provider, name, kind: 'marketplace', state, route: `/root/marketplace-integrations/${item.provider}` };
  }

  private fromProm(profile: PromProfile): ConnectionHealth {
    const statuses = profile.connections.map(connection => connection.status);
    const state: ConnectionState = !statuses.length ? 'disabled'
      : statuses.every(status => status === 'verified') ? 'connected'
      : statuses.every(status => status === 'not_tested' || status === 'untested') ? 'untested' : 'partial';
    return { key: 'prom', name: 'Prom.ua', kind: 'marketplace', state, route: '/root/marketplace-integrations/prom' };
  }
}
