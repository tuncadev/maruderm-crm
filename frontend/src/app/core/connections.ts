import { inject, Injectable, signal } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { AiIntegrationsApi, type AiIntegration, type AiProvider } from './ai-integrations';
import { MarketplacesApi, type PromProfile } from './marketplaces';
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
  readonly items = signal<ConnectionHealth[]>([]);
  readonly failed = signal(false);
  private loading?: Promise<void>;

  load(): Promise<void> {
    this.loading ??= Promise.allSettled([firstValueFrom(this.ai.list()), firstValueFrom(this.prom.get()), firstValueFrom(this.store.settings()), firstValueFrom(this.shipping.settings()), firstValueFrom(this.rozetka.settings())]).then(([ai, prom, store, shipping, rozetka]) => {
      this.failed.set([ai, prom, store, shipping, rozetka].some(result => result.status === 'rejected'));
      this.items.set([
        ...(store.status === 'fulfilled' ? [this.fromStore(store.value)] : []),
        ...(prom.status === 'fulfilled' ? [this.fromProm(prom.value)] : []),
        ...(rozetka.status === 'fulfilled' ? [this.fromRozetka(rozetka.value)] : []),
        // Owner request 2026-10-31: EVA and Kasta settings pages are in design preview; no stored connection yet.
        { key: 'kasta', name: 'Kasta', kind: 'marketplace', state: 'disabled', route: '/root/marketplace-integrations/kasta' },
        { key: 'eva', name: 'EVA', kind: 'marketplace', state: 'disabled', route: '/root/marketplace-integrations/eva' },
        ...(shipping.status === 'fulfilled' ? [this.fromShipping(shipping.value)] : []),
        ...(ai.status === 'fulfilled' ? ai.value.map(item => this.fromAi(item)) : []),
      ]);
    }).finally(() => { this.loading = undefined; });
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

  private fromProm(profile: PromProfile): ConnectionHealth {
    const statuses = profile.connections.map(connection => connection.status);
    const state: ConnectionState = !statuses.length ? 'disabled'
      : statuses.every(status => status === 'verified') ? 'connected'
      : statuses.every(status => status === 'not_tested' || status === 'untested') ? 'untested' : 'partial';
    return { key: 'prom', name: 'Prom.ua', kind: 'marketplace', state, route: '/root/marketplace-integrations/prom' };
  }
}
