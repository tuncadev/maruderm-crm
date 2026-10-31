<?php

namespace App;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Five fixed order steps for the order drawer (owner request 2026-10-30): order received, payment,
 * waybill created, delivering, delivered. A step is done only on recorded evidence from WooCommerce,
 * KeyCRM stages synced to WooCommerce, Prom or Nova Poshta tracking; dates are shown when the source has one.
 */
class OrderTimeline
{
    public const STEPS = ['received', 'payment', 'ttn', 'delivering', 'delivered'];

    public function __construct(private NovaPoshtaSettings $novaPoshta) {}

    public function woocommerce(array $order, string $statusKey, string $paymentType): array
    {
        $paid = $this->date($order['date_paid_gmt'] ?? null, true);
        // A completed cash-on-delivery or bank-transfer order was paid, even without a payment date.
        $settled = $paid === null && $statusKey === 'completed' && self::settlesOnCompletion($paymentType);
        $codAt = $settled && $paymentType === 'cash_on_delivery' ? 'collected' : null;
        $shipped = in_array($statusKey, ['shipment-created', 'ready-to-send', 'in-transit', 'completed'], true);

        return $this->build(
            $this->date($order['date_created_gmt'] ?? null, true),
            $this->payment($paid, $paymentType, $codAt, (string) ($order['payment_method_title'] ?? ''), $settled),
            ['done' => $shipped, 'at' => null, 'detail' => null],
            ['done' => in_array($statusKey, ['in-transit', 'completed'], true), 'at' => null, 'detail' => null],
            ['done' => $statusKey === 'completed', 'at' => $this->date($order['date_completed_gmt'] ?? null, true), 'detail' => null],
            in_array($statusKey, ['cancelled', 'failed', 'refunded'], true), null, false,
        );
    }

    /** Prom order plus Nova Poshta tracking when the order has a Nova Poshta waybill. */
    public function prom(array $order, ?string $trackingNumber, string $carrier, ?string $deliveryStatus): array
    {
        $payment = is_array($order['payment_data'] ?? null) ? $order['payment_data'] : [];
        $doc = null;
        $failed = false;
        if ($trackingNumber !== null && $carrier === 'nova_poshta') {
            try {
                $doc = $this->novaPoshta->track($trackingNumber, (string) ($order['phone'] ?? ''));
            } catch (Throwable) {
                $failed = true;
            }
            $failed = $failed || $doc === null;
        }
        $paid = in_array($payment['status'] ?? '', ['paid', 'paid_out'], true) ? $this->date($payment['status_modified'] ?? null) : null;
        $codAt = ($doc['LastCreatedOnTheBasisDocumentType'] ?? '') === 'RedeliveryGM' ? $this->date($doc['LastCreatedOnTheBasisDateTime'] ?? null) : null;
        $codCollected = $codAt !== null || ($order['delivery_provider_data']['unified_status'] ?? '') === 'delivered_cash_received';
        $method = (string) ($order['payment_option']['name'] ?? '');
        $delivered = $this->date($doc['RecipientDateTime'] ?? null);
        $arrived = $this->date($doc['ActualDeliveryDate'] ?? null);

        return $this->build(
            $this->date($order['date_created'] ?? null),
            $this->payment($paid, $codCollected ? 'cash_on_delivery' : self::promPaymentType($method, $payment), $codCollected ? ($codAt ?? 'collected') : null, $method),
            ['done' => $trackingNumber !== null, 'at' => $this->date($doc['DateCreated'] ?? null), 'detail' => $trackingNumber],
            ['done' => $arrived !== null || in_array($deliveryStatus, ['in_transit', 'arrived', 'delivered'], true), 'at' => $arrived,
                'detail' => $arrived !== null && is_string($doc['WarehouseRecipient'] ?? null) ? $doc['WarehouseRecipient'] : null],
            ['done' => $delivered !== null || $deliveryStatus === 'delivered', 'at' => $delivered, 'detail' => null],
            in_array($order['status'] ?? '', ['canceled', 'cancelled'], true), is_string($doc['Status'] ?? null) ? $doc['Status'] : null, $failed,
        );
    }

    /** Rozetka order: its payment record, waybill and stage-derived delivery progress (no carrier tracking call). */
    public function rozetka(array $order, ?string $trackingNumber, string $statusKey, ?string $deliveryStatus, ?string $paidAt): array
    {
        $method = (string) ($order['payment']['payment_method_name'] ?? '');
        $paymentType = self::rozetkaPaymentType($order);
        $settled = $paidAt === null && $statusKey === 'completed' && self::settlesOnCompletion($paymentType);
        $codAt = $settled && $paymentType === 'cash_on_delivery' ? 'collected' : null;

        return $this->build(
            $this->date($order['created'] ?? null),
            $this->payment($paidAt, $paymentType, $codAt, $method, $settled),
            ['done' => $trackingNumber !== null, 'at' => null, 'detail' => $trackingNumber],
            ['done' => in_array($deliveryStatus, ['in_transit', 'arrived', 'delivered'], true), 'at' => null, 'detail' => null],
            ['done' => $deliveryStatus === 'delivered', 'at' => null, 'detail' => null],
            $statusKey === 'cancelled', null, false,
        );
    }

    /** EVA and Kasta: built from the normalized row (payment state, waybill and delivery stage); no carrier tracking call. */
    public function marketplace(array $row, string $paymentType): array
    {
        // A paid cash-on-delivery order means the courier collected it, so show it as collected, not prepaid.
        $paid = $row['paymentStatus'] === 'paid';
        $cod = $paymentType === 'cash_on_delivery';

        return $this->build(
            $row['createdAt'],
            $this->payment($paid && ! $cod ? $row['createdAt'] : null, $paymentType, $paid && $cod ? 'collected' : null, (string) $row['paymentMethod']),
            ['done' => $row['trackingNumber'] !== null, 'at' => null, 'detail' => $row['trackingNumber']],
            ['done' => in_array($row['deliveryStatus'], ['in_transit', 'arrived', 'delivered'], true), 'at' => null, 'detail' => null],
            ['done' => $row['deliveryStatus'] === 'delivered' || $row['statusKey'] === 'completed', 'at' => null, 'detail' => null],
            in_array($row['statusKey'], ['cancelled', 'refunded'], true), null, false,
        );
    }

    /**
     * Sources never record cash collected on delivery or a transfer to the seller's own account,
     * so a completed order with either payment type counts as paid (Ozzy's rule).
     */
    public static function settlesOnCompletion(string $paymentType): bool
    {
        return in_array($paymentType, ['cash_on_delivery', 'bank_transfer'], true);
    }

    public static function rozetkaPaymentType(array $order): string
    {
        $type = (string) ($order['payment']['payment_type'] ?? $order['payment_type'] ?? '');

        return match (true) {
            $type === 'cash' || str_contains($type, 'cod') => 'cash_on_delivery',
            $type === '' => 'other',
            // Rozetka sends "no_cash" for "Оплата на рахунок продавця" (transfer to the seller's account).
            $type === 'no_cash' || str_contains($type, 'invoice') || str_contains($type, 'bank') => 'bank_transfer',
            default => 'card',
        };
    }

    /** WooCommerce payment type from Root's payment-method mapping; stock "cod"/"bacs" gateways are cash on delivery/bank transfer. */
    public static function wooPaymentType(array $order): string
    {
        $method = (string) ($order['payment_method'] ?? '');

        return (string) ((WooCommerceSettings::record()->settings['payment_methods'] ?? [])[$method] ?? match ($method) {
            'cod' => 'cash_on_delivery', 'bacs' => 'bank_transfer', default => 'other',
        });
    }

    /** Prom has no payment type field, so only clear payment option wording is classified. */
    private static function promPaymentType(string $method, array $payment): string
    {
        $name = mb_strtolower($method);

        return match (true) {
            ! empty($payment['type']) && $payment['type'] !== 'cash_on_delivery' => 'card',
            str_contains($name, 'налож') || str_contains($name, 'наклад') || str_contains($name, 'післяплат') || str_contains($name, 'при отрим') || str_contains($name, 'при получ') => 'cash_on_delivery',
            str_contains($name, 'на счет') || str_contains($name, 'на рахунок') || str_contains($name, 'рахунок') || str_contains($name, 'безгот') || str_contains($name, 'переказ') => 'bank_transfer',
            default => 'other',
        };
    }

    /** Payment step: paid, cash on delivery (collected or awaiting), waiting for bank transfer, or not paid yet. */
    private function payment(?string $paidAt, string $type, ?string $codAt, string $method, bool $settled = false): array
    {
        $state = match (true) {
            $paidAt !== null || ($settled && $type !== 'cash_on_delivery') => 'paid',
            $type === 'cash_on_delivery' => $codAt !== null ? 'cod_collected' : 'cod_waiting',
            $type === 'bank_transfer' => 'bank_waiting',
            default => 'unpaid',
        };

        return ['done' => in_array($state, ['paid', 'cod_collected'], true), 'at' => $paidAt ?? ($codAt !== 'collected' ? $codAt : null),
            'state' => $state, 'detail' => $method !== '' ? $method : null];
    }

    private function build(?string $created, array $payment, array $ttn, array $delivering, array $delivered, bool $cancelled, ?string $carrierStatus, bool $failed): array
    {
        $steps = ['received' => ['done' => true, 'at' => $created, 'detail' => null], 'payment' => $payment,
            'ttn' => $ttn, 'delivering' => $delivering, 'delivered' => $delivered];

        return ['timeline' => array_map(fn (string $key): array => ['key' => $key, 'state' => $steps[$key]['state'] ?? null,
            'done' => (bool) $steps[$key]['done'], 'at' => $steps[$key]['at'], 'detail' => $steps[$key]['detail']], self::STEPS),
            'cancelled' => $cancelled, 'trackingStatus' => $carrierStatus, 'trackingFailed' => $failed];
    }

    /** Accepts ISO and the carrier's local formats; carrier and Prom dates without an offset are Kyiv time. */
    private function date(mixed $at, bool $utc = false): ?string
    {
        if (! is_string($at) || trim($at) === '' || str_starts_with($at, '0000')) {
            return null;
        }
        $at = trim($at);
        $zone = $utc ? 'UTC' : 'Europe/Kyiv';
        foreach (['d-m-Y H:i:s', 'd.m.Y H:i:s', 'Y-m-d H:i:s'] as $format) {
            try {
                $parsed = CarbonImmutable::createFromFormat('!'.$format, $at, $zone);
            } catch (Throwable) {
                continue;
            }
            if ($parsed && $parsed->format($format) === $at) {
                return $parsed->utc()->toIso8601String();
            }
        }
        try {
            return CarbonImmutable::parse($at, $zone)->utc()->toIso8601String();
        } catch (Throwable) {
            return null;
        }
    }
}
