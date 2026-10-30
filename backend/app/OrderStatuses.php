<?php

namespace App;

class OrderStatuses
{
    // Mirrors verified Maruderm WordPress/KeyCRM stages; fulfillment does not imply payment.
    private const MAP = [
        'pending' => ['pending', 'pending'], 'processing' => ['processing', 'processing'],
        'on-hold' => ['on-hold', 'pending'], 'completed' => ['completed', 'success'],
        'cancelled' => ['cancelled', 'cancelled'], 'failed' => ['failed', 'failed'],
        'refunded' => ['refunded', 'refunded'], 'checkout-draft' => ['checkout-draft', 'neutral'],
        'keycrm-new' => ['new', 'pending'], 'keycrm-1' => ['new', 'pending'],
        'confirmed' => ['confirmed', 'processing'], 'keycrm-2' => ['confirmed', 'processing'],
        'wait-prepayment' => ['awaiting-prepayment', 'pending'], 'keycrm-4' => ['awaiting-prepayment', 'pending'],
        'ttn-created' => ['shipment-created', 'processing'], 'keycrm-8' => ['shipment-created', 'processing'],
        'ready-to-send' => ['ready-to-send', 'processing'], 'keycrm-9' => ['ready-to-send', 'processing'],
        'departing' => ['in-transit', 'shipped'], 'keycrm-10' => ['in-transit', 'shipped'],
        'keycrm-12' => ['completed', 'success'], 'keycrm-19' => ['cancelled', 'cancelled'],
        'keycrm-20' => ['paid', 'paid'],
        // Prom.ua stages, prefixed by PromOrders so they never collide with WooCommerce slugs.
        'prom-pending' => ['new', 'pending'], 'prom-received' => ['confirmed', 'processing'],
        'prom-paid' => ['paid', 'paid'], 'prom-delivered' => ['completed', 'success'],
        'prom-canceled' => ['cancelled', 'cancelled'], 'prom-cancelled' => ['cancelled', 'cancelled'],
        'prom-draft' => ['checkout-draft', 'neutral'],
    ];

    public static function describe(string $slug): array
    {
        [$key, $tone] = self::MAP[$slug] ?? [$slug, 'neutral'];

        return ['slug' => $slug, 'key' => $key, 'tone' => $tone];
    }

    public static function options(array $orders): array
    {
        $slugs = ['pending', 'processing', 'on-hold', 'completed', 'cancelled', 'failed', 'refunded', 'checkout-draft',
            'keycrm-new', 'confirmed', 'wait-prepayment', 'ttn-created', 'ready-to-send', 'departing', 'keycrm-12', 'keycrm-19', 'keycrm-20'];
        $slugs = array_unique([...$slugs, ...array_column($orders, 'status')]);

        return array_values(array_map(self::describe(...), $slugs));
    }

    public static function includedInValue(string $slug): bool
    {
        return ! in_array(self::describe($slug)['key'], ['cancelled', 'failed', 'refunded', 'checkout-draft'], true);
    }
}
