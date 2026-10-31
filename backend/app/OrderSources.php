<?php

namespace App;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Owner rule (2026-10-31): the one registry of order sources. Every page that shows orders, customers or figures
 * reads through it, so a marketplace's data appears everywhere as soon as it is configured and disappears when its
 * credentials are removed. A new marketplace only needs a MarketplaceOrders reader added to marketplaces().
 */
class OrderSources
{
    public function __construct(private WooCommerceOrders $store, private PromOrders $prom, private RozetkaOrders $rozetka,
        private EvaOrders $eva, private KastaOrders $kasta) {}

    /** @return array<string, MarketplaceOrders> */
    public function marketplaces(): array
    {
        return ['prom' => $this->prom, 'rozetka' => $this->rozetka, 'eva' => $this->eva, 'kasta' => $this->kasta];
    }

    /** @return array<string, MarketplaceOrders> only the configured marketplaces */
    public function active(): array
    {
        return array_filter($this->marketplaces(), fn (MarketplaceOrders $reader): bool => $reader->identity() !== '');
    }

    /** Changes whenever the store or any marketplace account changes, for cache keys. */
    public function identity(): string
    {
        return hash('sha256', implode('|', [(string) config('services.woocommerce.url'), (string) config('services.woocommerce.key'),
            ...array_map(fn (MarketplaceOrders $reader): string => $reader->identity(), $this->marketplaces())]));
    }

    /** @return array{0: array, 1: string[]} table rows; the store is required, an unreachable marketplace is reported instead. */
    public function tableRows(string $search = ''): array
    {
        $rows = $this->store->tableRows($search);
        $unavailable = [];
        foreach ($this->active() as $source => $reader) {
            try {
                $rows = [...$rows, ...$reader->tableRows($search)];
            } catch (Throwable) {
                $unavailable[] = $source;
            }
        }

        return [$rows, $unavailable];
    }

    /** @return array{0: array, 1: string[]} overview rows of every configured marketplace (the store's are read separately) */
    public function marketplaceOverviewRows(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $rows = [];
        $unavailable = [];
        foreach ($this->active() as $source => $reader) {
            try {
                $rows = [...$rows, ...$reader->overviewRows($start, $end)];
            } catch (Throwable) {
                $unavailable[] = $source;
            }
        }

        return [$rows, $unavailable];
    }
}
