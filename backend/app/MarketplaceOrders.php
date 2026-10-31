<?php

namespace App;

use Carbon\CarbonImmutable;

/** A read-only marketplace order reader plugged into OrderSources. */
interface MarketplaceOrders
{
    /** Revision fingerprint for caches; empty while the marketplace is not configured, which hides its data. */
    public function identity(): string;

    /** Order-table rows (same shape as WooCommerce rows); throws rather than return a partial collection. */
    public function tableRows(string $search): array;

    /** Rows shaped like the WooCommerce overview fields. */
    public function overviewRows(CarbonImmutable $start, CarbonImmutable $end): array;
}
