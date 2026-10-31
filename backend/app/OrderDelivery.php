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

    /** Rozetka names the carrier in delivery_service_name, e.g. "ROZETKA Delivery" or "Нова Пошта". */
    public static function rozetkaCarrier(array $delivery): string
    {
        $name = mb_strtolower((string) ($delivery['delivery_service_name'] ?? ''));

        return match (true) {
            $name === '' => 'none',
            str_contains($name, 'rozetka') || str_contains($name, 'розетка') => 'rozetka',
            str_contains($name, 'нова') || str_contains($name, 'nova') => 'nova_poshta',
            str_contains($name, 'укрпошт') || str_contains($name, 'ukrposhta') => 'ukrposhta',
            str_contains($name, 'meest') || str_contains($name, 'міст') => 'meest',
            str_contains($name, 'самовив') || str_contains($name, 'pickup') => 'pickup',
            str_contains($name, "кур'єр") || str_contains($name, 'courier') => 'courier',
            default => 'other',
        };
    }

    /** Delivery stage from Rozetka's own order stage id; a waybill alone means the label exists. */
    public static function rozetkaStatus(int $status, ?string $trackingNumber): ?string
    {
        return match (true) {
            in_array($status, [11, 12, 19, 71, 83, 84, 85, 89, 90, 91], true) => 'returned',
            in_array($status, [6, 68, 86, 87, 92], true) => 'delivered',
            in_array($status, [5, 65, 66, 74, 76], true) => 'arrived',
            in_array($status, [3, 4, 56, 57, 58, 59, 60, 62, 63, 64, 67, 69, 73, 78, 82], true) => 'in_transit',
            $trackingNumber !== null => 'label_created',
            default => null,
        };
    }

    /** Carrier waybill numbers are digits only; anything else is dropped rather than shown. */
    public static function trackingNumber(mixed $value): ?string
    {
        $value = is_scalar($value) ? preg_replace('/\s+/', '', (string) $value) : '';

        return preg_match('/^\d{8,20}$/D', $value) ? $value : null;
    }

    /** Carrier from a marketplace delivery method or type such as "novaposhta_warehouse" or "meest". */
    public static function carrierFrom(string $method): string
    {
        return self::guess($method);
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
