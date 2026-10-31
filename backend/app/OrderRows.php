<?php

namespace App;

use Throwable;

/** Normalized order-table rows from every source; the store is required, an unreachable marketplace is reported instead. */
class OrderRows
{
    public function __construct(private WooCommerceOrders $orders, private PromOrders $prom, private RozetkaOrders $rozetka) {}

    /** @return array{0: array, 1: string[]} rows, then the marketplaces that could not be read */
    public function all(): array
    {
        $rows = $this->orders->tableRows('');
        $unavailable = [];
        foreach (['prom' => $this->prom, 'rozetka' => $this->rozetka] as $source => $reader) {
            if ($reader->identity() === '') {
                continue;
            }
            try {
                $rows = [...$rows, ...$reader->tableRows('')];
            } catch (Throwable) {
                $unavailable[] = $source;
            }
        }

        return [$rows, $unavailable];
    }

    /** Changes whenever a connected store or marketplace account changes, for cache keys. */
    public function identity(): string
    {
        return hash('sha256', (string) config('services.woocommerce.url').'|'.$this->prom->identity().'|'.$this->rozetka->identity());
    }
}
