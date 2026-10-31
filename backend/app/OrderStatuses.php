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
        // EVA Merchant API status ids, prefixed by EvaOrders.
        'eva-1' => ['new', 'pending'], 'eva-11' => ['confirmed', 'processing'], 'eva-12' => ['shipment-created', 'processing'],
        'eva-5' => ['in-transit', 'shipped'], 'eva-7' => ['completed', 'success'],
        'eva-9' => ['cancelled', 'cancelled'], 'eva-10' => ['cancelled', 'cancelled'],
        // Kasta Hub status types (latest status of the order), prefixed by KastaOrders.
        'kasta-Created' => ['new', 'pending'], 'kasta-PaymentReceived' => ['paid', 'paid'],
        'kasta-ConfirmedBySupplier' => ['confirmed', 'processing'], 'kasta-Packed' => ['ready-to-send', 'processing'],
        'kasta-AnnouncedForDelivery' => ['shipment-created', 'processing'], 'kasta-SentToDelivery' => ['in-transit', 'shipped'],
        'kasta-AtLocation' => ['in-transit', 'shipped'], 'kasta-Delivered' => ['completed', 'success'],
        'kasta-MoneySettleSuccess' => ['completed', 'success'], 'kasta-Cancelled' => ['cancelled', 'cancelled'],
        'kasta-CancellationRequested' => ['cancelled', 'cancelled'], 'kasta-Refunded' => ['refunded', 'refunded'],
    ];

    /**
     * Rozetka Seller API stage ids (WordPress maruderm-rozetka-status-sync/statuses.json) grouped onto CRM keys.
     * Group 3 cancellations and group 4 returns are all cancelled; the return itself shows as the delivery stage.
     */
    private const ROZETKA = [
        'new' => [1, 7, 26, 47, 48, 52, 53, 54, 70, 79],
        'confirmed' => [2, 15, 27, 46, 61, 80, 81],
        'awaiting-prepayment' => [55],
        'in-transit' => [3, 4, 5, 56, 57, 58, 59, 60, 62, 63, 64, 65, 66, 67, 69, 73, 74, 76, 78, 82],
        'completed' => [6, 68, 86, 87, 92],
    ];

    private const TONES = ['new' => 'pending', 'confirmed' => 'processing', 'awaiting-prepayment' => 'pending',
        'in-transit' => 'shipped', 'completed' => 'success', 'cancelled' => 'cancelled'];

    public static function describe(string $slug): array
    {
        [$key, $tone] = self::MAP[$slug] ?? match (true) {
            (bool) preg_match('/^rozetka-(\d+)$/D', $slug, $id) => self::rozetka((int) $id[1]),
            // Kasta returns and money refunds (Return*, MoneyRefund*) count as refunded.
            (bool) preg_match('/^kasta-(Return|MoneyRefund)/', $slug) => ['refunded', 'refunded'],
            default => [$slug, 'neutral'],
        };

        return ['slug' => $slug, 'key' => $key, 'tone' => $tone];
    }

    /** Every listed Rozetka id maps to a stage; an unlisted id is one of Rozetka's many cancellation reasons. */
    private static function rozetka(int $id): array
    {
        foreach (self::ROZETKA as $key => $ids) {
            if (in_array($id, $ids, true)) {
                return [$key, self::TONES[$key]];
            }
        }

        return ['cancelled', 'cancelled'];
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
