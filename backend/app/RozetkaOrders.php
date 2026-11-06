<?php

namespace App;

use App\Models\MarketplaceAccount;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Read-only Rozetka Seller API orders (GET only); the CRM never changes Rozetka statuses, shipments or payments.
 * orders/search returns one status group per "type" (1 in progress, 2 successful, 3 unsuccessful), so all three are read.
 */
class RozetkaOrders implements MarketplaceOrders
{
    public const EXPAND = 'delivery,purchases,payment,status_payment';

    private const TYPES = [1, 2, 3];

    private const MAX_PAGES = 50;

    public function __construct(private RozetkaSettings $settings) {}

    /** Revision fingerprint for caches built from Rozetka data; empty when no account is saved. */
    public function identity(): string
    {
        $item = RozetkaSettings::configured();

        return $item ? 'rozetka:'.$item->revision : '';
    }

    /** Order-table rows; throws rather than return a partial collection. */
    public function tableRows(string $search): array
    {
        $rows = array_map(fn (array $order): array => $this->row($order), $this->collect());
        $search = trim($search);

        return $search === '' ? $rows : array_values(array_filter($rows, fn (array $row): bool => mb_stripos(implode(' ', [
            $row['number'], $row['customer'], (string) $row['trackingNumber'], ...array_column($row['products'], 'name'), ...array_column($row['products'], 'sku'),
        ]), $search) !== false));
    }

    /** Rows shaped like the WooCommerce overview fields so OrderOverview aggregates every source alike. */
    public function overviewRows(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $rows = [];
        foreach ($this->collect() as $order) {
            $row = $this->row($order);
            $created = CarbonImmutable::parse($row['createdAt']);
            if ($created->lt($start) || $created->gt($end)) {
                continue;
            }
            $paidAt = $this->paidAt($order);
            $rows[] = ['status' => $row['status'], 'currency' => $row['currency'], 'total' => $row['total'],
                'date_created_gmt' => $created->utc()->format('Y-m-d\TH:i:s'),
                'date_paid_gmt' => $paidAt ? CarbonImmutable::parse($paidAt)->utc()->format('Y-m-d\TH:i:s') : null,
                'paid' => $row['paymentStatus'] === 'paid'];
        }

        return $rows;
    }

    public function find(int $id): ?array
    {
        $item = RozetkaSettings::configured();
        if (! $item) {
            return null;
        }
        $order = $this->settings->get($item, '/orders/'.$id, ['expand' => self::EXPAND]);
        if (($order['id'] ?? null) !== $id) {
            return null;
        }
        $row = $this->row($order);
        $delivery = is_array($order['delivery'] ?? null) ? $order['delivery'] : [];

        return [...$row, ...app(OrderTimeline::class)->rozetka($order, $row['trackingNumber'], $row['statusKey'], $row['deliveryStatus'], $this->paidAt($order)),
            'billing' => array_filter([
                'first_name' => (string) ($order['user_title']['first_name'] ?? ''), 'last_name' => (string) ($order['user_title']['last_name'] ?? ''),
                'email' => (string) ($order['user']['email'] ?? ''), 'phone' => (string) ($order['user_phone'] ?? ''),
            ]),
            'shipping' => array_filter([
                'first_name' => (string) ($delivery['recipient_first_name'] ?? ''), 'last_name' => (string) ($delivery['recipient_last_name'] ?? ''),
                'phone' => (string) ($delivery['recipient_phone'] ?? ''), 'city' => $row['city'],
                'address_1' => trim(implode(' ', array_filter([(string) ($delivery['place_street'] ?? ''), (string) ($delivery['place_number'] ?? ''), (string) ($delivery['place_house'] ?? '')]))),
            ]),
            'paidAt' => $this->paidAt($order),
            'shippingTotal' => $this->decimal($delivery['cost'] ?? 0),
            'taxTotal' => '0', 'discountTotal' => $this->decimal(max(0, (float) ($order['amount'] ?? 0) - (float) ($order['amount_with_discount'] ?? $order['amount'] ?? 0))),
            'lines' => array_values(array_map(fn (array $purchase, int $index): array => [
                'id' => $index, 'name' => (string) ($purchase['item']['name_ua'] ?? $purchase['item_name'] ?? ''),
                'sku' => (string) ($purchase['item']['article'] ?? ''), 'quantity' => $this->quantity($purchase['quantity'] ?? 0),
                'subtotal' => $this->decimal($purchase['cost'] ?? 0), 'total' => $this->decimal($purchase['cost_with_discount'] ?? $purchase['cost'] ?? 0), 'tax' => '0',
                'image' => WooCommerceClient::validUrl($purchase['item']['photo_preview'] ?? null) ? $purchase['item']['photo_preview'] : null,
            ], $this->purchases($order), array_keys($this->purchases($order)))),
        ];
    }

    /** Every page of each status group, cached briefly per account revision because Rozetka limits request rates. */
    private function collect(): array
    {
        $item = RozetkaSettings::configured();
        if (! $item) {
            return [];
        }

        return Cache::remember('rozetka.orders.'.SourceIdentity::integration($item), 60, fn (): array => $this->fetch($item));
    }

    private function fetch(MarketplaceAccount $item): array
    {
        $orders = [];
        $deadline = microtime(true) + 25;
        foreach (self::TYPES as $type) {
            for ($page = 1; ; $page++) {
                if ($page > self::MAX_PAGES || microtime(true) > $deadline) {
                    throw new RuntimeException('Rozetka order collection exceeds the safe limit.');
                }
                $content = $this->settings->get($item, '/orders/search', ['type' => $type, 'page' => $page, 'expand' => self::EXPAND]);
                $data = $content['orders'] ?? null;
                if (! is_array($data) || ! array_is_list($data)) {
                    throw new RuntimeException('Invalid Rozetka order collection.');
                }
                foreach ($data as $order) {
                    if (! is_int($order['id'] ?? null)) {
                        throw new RuntimeException('Invalid Rozetka order.');
                    }
                    $orders[$order['id']] = $order;
                }
                if ($page >= (int) ($content['_meta']['pageCount'] ?? 1)) {
                    break;
                }
            }
        }

        return array_values($orders);
    }

    private function row(array $order): array
    {
        if (! is_int($order['id'] ?? null) || $order['id'] < 1 || ! is_int($order['status'] ?? null) || empty($order['created'])) {
            throw new RuntimeException('Invalid Rozetka order.');
        }
        // Prefixed slugs keep Rozetka's numeric stages apart from WooCommerce and Prom slugs.
        $slug = 'rozetka-'.$order['status'];
        $status = OrderStatuses::describe($slug);
        $delivery = is_array($order['delivery'] ?? null) ? $order['delivery'] : [];
        $products = array_map(fn (array $purchase): array => [
            'name' => (string) ($purchase['item']['name_ua'] ?? $purchase['item_name'] ?? ''), 'sku' => (string) ($purchase['item']['article'] ?? ''),
            'quantity' => $this->quantity($purchase['quantity'] ?? 0),
            'total' => $this->decimal($purchase['cost_with_discount'] ?? $purchase['cost'] ?? 0),
        ], $this->purchases($order));
        $tracking = $this->trackingNumber($order['ttn'] ?? null);

        return [
            'statusKey' => $status['key'], 'statusTone' => $status['tone'],
            'id' => $order['id'], 'number' => (string) $order['id'], 'status' => $slug,
            'currency' => 'UAH', 'total' => $this->decimal($order['amount_with_discount'] ?? $order['amount'] ?? null),
            'createdAt' => $this->kyiv($order['created']),
            'customer' => trim((string) ($order['user_title']['full_name'] ?? '')),
            'city' => (string) ($delivery['city']['name_ua'] ?? $delivery['city']['title'] ?? ''),
            'itemCount' => array_sum(array_column($products, 'quantity')),
            'paymentMethod' => (string) ($order['payment']['payment_method_name'] ?? ''),
            'shippingMethods' => isset($delivery['delivery_service_name']) ? [(string) $delivery['delivery_service_name']] : [],
            // Rozetka never records cash on delivery or transfers to the seller's account; completed ones count as paid.
            'paymentStatus' => $this->paidAt($order) !== null
                || ($status['key'] === 'completed' && OrderTimeline::settlesOnCompletion(OrderTimeline::rozetkaPaymentType($order))) ? 'paid' : 'unrecorded',
            'source' => 'rozetka', 'products' => $products,
            'carrier' => OrderDelivery::rozetkaCarrier($delivery), 'deliveryStatus' => OrderDelivery::rozetkaStatus($order['status'], $tracking),
            'trackingNumber' => $tracking, 'adminUrl' => null,
            'contact' => ['email' => (string) ($order['user']['email'] ?? ''), 'phone' => (string) ($order['user_phone'] ?? '')],
        ];
    }

    /** Paid only on Rozetka's own payment record; cash on delivery stays unrecorded until Rozetka marks it paid. */
    private function paidAt(array $order): ?string
    {
        $payment = $order['status_payment'] ?? ($order['payment']['payment_status'] ?? null);
        if (! is_array($payment) || ($payment['name'] ?? '') !== 'paid' || empty($payment['created_at'])) {
            return null;
        }

        return $this->kyiv($payment['created_at']);
    }

    /** Carrier digits, or a ROZETKA Delivery waybill such as "ABC-123456789"; anything else is dropped. */
    private function trackingNumber(mixed $value): ?string
    {
        $value = is_scalar($value) ? strtoupper(preg_replace('/\s+/', '', (string) $value)) : '';

        return preg_match('/^[A-Z]{2,5}-\d{6,20}$/D', $value) ? $value : OrderDelivery::trackingNumber($value);
    }

    private function purchases(array $order): array
    {
        $purchases = $order['purchases'] ?? [];
        if (! is_array($purchases) || ! array_is_list($purchases)) {
            throw new RuntimeException('Invalid Rozetka purchases.');
        }

        return array_values(array_filter($purchases, 'is_array'));
    }

    /** Rozetka sends local "Y-m-d H:i:s" times without an offset; they are Kyiv time. */
    private function kyiv(mixed $value): string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value)) {
            throw new RuntimeException('Invalid Rozetka date.');
        }

        return CarbonImmutable::createFromFormat('Y-m-d H:i:s', $value, 'Europe/Kyiv')->utc()->toIso8601String();
    }

    private function decimal(mixed $value): string
    {
        if (! is_numeric($value) || (float) $value < 0) {
            throw new RuntimeException('Invalid Rozetka amount.');
        }

        return number_format((float) $value, 2, '.', '');
    }

    private function quantity(mixed $value): int|float
    {
        if (! is_numeric($value) || (float) $value < 0 || ! is_finite((float) $value)) {
            throw new RuntimeException('Invalid Rozetka quantity.');
        }

        return $value + 0;
    }
}
