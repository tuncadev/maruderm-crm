import { inject, Injectable, signal } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { AiIntegrationsApi, type AiIntegration, type AiProvider } from './ai-integrations';
import { MarketplacesApi, type PromProfile } from './marketplaces';
import { StoreApi, type StoreIntegration } from './store';

export type ConnectionKey = 'woocommerce' | 'prom' | AiProvider;
export type ConnectionState = 'connected' | 'partial' | 'untested' | 'disabled' | 'rejected' | 'server';
export interface ConnectionHealth {
  key: ConnectionKey;
  name: string;
  kind: 'store' | 'marketplace' | 'ai';
  state: ConnectionState;
  route: string;
}

// Summarises the existing Root-only integration reads for the shell and dashboard.
@Injectable({ providedIn: 'root' })
export class ConnectionsHealth {
  private readonly ai = inject(AiIntegrationsApi);
  private readonly prom = inject(MarketplacesApi);
  private readonly store = inject(StoreApi);
  readonly items = signal<ConnectionHealth[]>([]);
  readonly failed = signal(false);
  private loading?: Promise<void>;

  load(): Promise<void> {
    this.loading ??= Promise.allSettled([firstValueFrom(this.ai.list()), firstValueFrom(this.prom.get()), firstValueFrom(this.store.settings())]).then(([ai, prom, store]) => {
      this.failed.set(ai.status === 'rejected' || prom.status === 'rejected' || store.status === 'rejected');
      this.items.set([
        ...(store.status === 'fulfilled' ? [this.fromStore(store.value)] : []),
        ...(prom.status === 'fulfilled' ? [this.fromProm(prom.value)] : []),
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

  private fromProm(profile: PromProfile): ConnectionHealth {
    const statuses = profile.connections.map(connection => connection.status);
    const state: ConnectionState = !statuses.length ? 'disabled'
      : statuses.every(status => status === 'verified') ? 'connected'
      : statuses.every(status => status === 'not_tested' || status === 'untested') ? 'untested' : 'partial';
    return { key: 'prom', name: 'Prom.ua', kind: 'marketplace', state, route: '/root/marketplace-integrations/prom' };
  }
}
