<?php

namespace App;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Owner rule (2026-10-31): the one registry of order sources. Every page that shows orders, customers or figures
 * reads through it, so a marketplace's data appears everywhere as soon as it is configured and disappears when its
 * credentials are removed. A new marketplace only needs a MarketplaceOrders reader added to marketplaces().
 */
class OrderSources
{
    private array $snapshot = [];

    public function metadata(): array
    {
        if (app(OrderMirror::class)->enabled()) {
            $sync = app(OrderMirror::class)->metadata();

            return [...$this->snapshot, 'complete' => ($this->snapshot['complete'] ?? false) && $sync['complete'], 'woocommerce' => $sync];
        }

        return $this->snapshot;
    }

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
        return hash('sha256', implode('|', [SourceIdentity::instance(), app(WooCommerceClient::class)->identity(),
            app(OrderMirror::class)->enabled() ? (string) app(OrderMirror::class)->metadata()['revision'] : 'live',
            ...array_map(fn (MarketplaceOrders $reader): string => $reader->identity(), $this->marketplaces())]));
    }

    /** @return array{0: array, 1: string[]} table rows; the store is required, an unreachable marketplace is reported instead. */
    public function tableRows(string $search = ''): array
    {
        $snapshot = Cache::remember('orders.snapshot.'.$this->identity().'.'.hash('sha256', $search), 30, function () use ($search): array {
            $rows = array_map(fn (array $row): array => [...$row, 'origin' => 'woocommerce'], $this->store->tableRows($search));
            $unavailable = [];
            foreach ($this->active() as $source => $reader) {
                try {
                    $rows = [...$rows, ...array_map(fn (array $row): array => [...$row, 'origin' => $source], $reader->tableRows($search))];
                } catch (Throwable) {
                    $unavailable[] = $source;
                }
            }
            $rows = OrderDuplicates::annotate($rows);

            return ['rows' => $rows, 'unavailable' => $unavailable, 'assembledAt' => now()->toIso8601String()];
        });
        $this->snapshot = ['complete' => $snapshot['unavailable'] === [], 'assembledAt' => $snapshot['assembledAt'], 'cacheSeconds' => 30,
            'duplicateCandidates' => count(array_unique(array_filter(array_column($snapshot['rows'], 'duplicateCandidate')))),
            'totalsIncludeCandidates' => true];

        return [$snapshot['rows'], $snapshot['unavailable']];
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
