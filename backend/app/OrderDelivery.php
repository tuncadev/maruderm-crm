<?php

namespace App;

/**
 * Carrier and delivery stage shown on the Orders table. Only explicit data is used: a Root-mapped or
 * recognisable WooCommerce shipping method, Prom's carrier record, and stages that KeyCRM/Prom report.
 */
class OrderDelivery
{
    public const CARRIERS = ['nova_poshta', 'ukrposhta', 'meest', 'rozetka', 'pickup', 'courier', 'other', 'none'];

    public const STATUSES = ['label_created', 'in_transit', 'arrived', 'delivered', 'returned', 'unknown'];

    /** WooCommerce: Root's method mapping first, then the shipping method id. */
    public static function wooCarrier(array $shippingLines, array $mapping): string
    {
        $line = $shippingLines[0] ?? null;
        if (! is_array($line)) {
            return 'none';
        }
        $id = (string) ($line['method_id'] ?? '');
        $mapped = $mapping[$id.':'.(int) ($line['instance_id'] ?? 0)] ?? null;
        if (is_string($mapped) && in_array($mapped, ['nova_poshta', 'ukrposhta', 'courier', 'pickup'], true)) {
            return $mapped;
        }

        return self::guess($id);
    }

    /** WooCommerce has no tracking data; only the KeyCRM shipment stages synced to the order are shown. */
    public static function wooStatus(string $statusKey): ?string
    {
        return match ($statusKey) {
            'shipment-created', 'ready-to-send' => 'label_created',
            'in-transit' => 'in_transit',
            default => null,
        };
    }

    public static function promCarrier(array $order): string
    {
        $provider = (string) ($order['delivery_provider_data']['provider'] ?? '');

        return $provider !== '' ? self::guess($provider) : (isset($order['delivery_option']) ? 'other' : 'none');
    }

    public static function promStatus(array $order): ?string
    {
        $status = strtolower((string) ($order['delivery_provider_data']['unified_status'] ?? ''));

        return match (true) {
            $status === '' => null,
            str_contains($status, 'return') || str_contains($status, 'refus') => 'returned',
            str_starts_with($status, 'delivered') || str_contains($status, 'received') => 'delivered',
            str_contains($status, 'arrived') || str_contains($status, 'warehouse') => 'arrived',
            str_contains($status, 'transit') || str_contains($status, 'sent') || str_contains($status, 'way') => 'in_transit',
            str_contains($status, 'created') || str_contains($status, 'registered') => 'label_created',
            default => 'unknown',
        };
    }

    /** Carrier waybill numbers are digits only; anything else is dropped rather than shown. */
    public static function trackingNumber(mixed $value): ?string
    {
        $value = is_scalar($value) ? preg_replace('/\s+/', '', (string) $value) : '';

        return preg_match('/^\d{8,20}$/D', $value) ? $value : null;
    }

    private static function guess(string $id): string
    {
        $id = strtolower($id);

        return match (true) {
            str_contains($id, 'nova_poshta') || str_contains($id, 'novaposhta') || str_contains($id, 'nova-poshta') => 'nova_poshta',
            str_contains($id, 'ukrposhta') => 'ukrposhta',
            str_contains($id, 'meest') => 'meest',
            str_contains($id, 'rozetka') => 'rozetka',
            str_contains($id, 'pickup') => 'pickup',
            str_contains($id, 'courier') => 'courier',
            default => 'other',
        };
    }
}
