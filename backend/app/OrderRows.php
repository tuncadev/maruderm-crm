<?php

namespace App;

/** Normalized order-table rows from every configured source (see OrderSources). */
class OrderRows
{
    public function __construct(private OrderSources $sources) {}

    /** @return array{0: array, 1: string[]} rows, then the marketplaces that could not be read */
    public function all(): array
    {
        return $this->sources->tableRows('');
    }

    public function metadata(): array
    {
        return $this->sources->metadata();
    }

    /** Changes whenever a connected store or marketplace account changes, for cache keys. */
    public function identity(): string
    {
        return $this->sources->identity();
    }
}
