<?php

namespace App;

use App\Models\MarketplaceAccount;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Read-only Kasta Hub orders (GET /api/orders/list, cursor paging until `remains` is 0). An order has no top-level
 * date or total: the date is its "Created" status and the total is the sum of paid_price × quantity.
 */
class KastaOrders implements MarketplaceOrders
{
    private const PAGE = 100;

    private const MAX_PAGES = 100;

    public function __construct(private KastaSettings $settings) {}

    public static function configured(): ?MarketplaceAccount
    {
        $item = MarketplaceAccount::find('kasta');

        return $item && app(KastaSettings::class)->configured($item) ? $item : null;
    }

    public function identity(): string
    {
        $item = self::configured();

        return $item ? 'kasta:'.$item->revision : '';
    }

    public function tableRows(string $search): array
    {
        return MarketplaceRows::search(array_map(fn (array $order): array => $this->row($order), $this->collect()), $search);
    }

    public function overviewRows(CarbonImmutable $start, CarbonImmutable $end): array
    {
        return MarketplaceRows::overview(array_map(fn (array $order): array => $this->row($order), $this->collect()), $start, $end);
    }

    public function find(string $id): ?array
    {
        $item = self::configured();
        if (! $item || ! preg_match('/^[\w-]{1,40}$/D', $id)) {
            return null;
        }
        $order = collect($this->settings->get($item, '/api/orders/list?order_id[]='.rawurlencode($id))['items'] ?? [])
            ->first(fn ($order): bool => is_array($order) && MarketplaceRows::text($order['id'] ?? null) === $id);
        if (! $order) {
            return null;
        }
        $row = $this->row($order);
        $client = is_array($order['client'] ?? null) ? $order['client'] : [];
        $address = is_array($order['shipping_address'] ?? null) ? $order['shipping_address'] : [];

        return [...$row, ...app(OrderTimeline::class)->marketplace($row, ($order['requested_payment_method'] ?? '') === 'cod' ? 'cash_on_delivery' : 'card'),
            'billing' => array_filter(['first_name' => MarketplaceRows::text($client['first_name'] ?? null), 'last_name' => MarketplaceRows::text($client['last_name'] ?? null),
                'phone' => MarketplaceRows::text($client['phone'] ?? null), 'email' => MarketplaceRows::text($address['email'] ?? null)]),
            'shipping' => array_filter(['first_name' => MarketplaceRows::text($address['first_name'] ?? null), 'last_name' => MarketplaceRows::text($address['last_name'] ?? null),
                'phone' => MarketplaceRows::text($address['phone'] ?? null), 'city' => $row['city'],
                'address_1' => trim(implode(' ', array_filter([MarketplaceRows::text($address['warehouse']['name'] ?? null), MarketplaceRows::text($address['warehouse']['number'] ?? null)])))]),
            'paidAt' => $this->paidAt($order),
            'shippingTotal' => MarketplaceRows::decimal($order['delivery_properties']['cost'] ?? 0), 'taxTotal' => '0',
            'discountTotal' => MarketplaceRows::decimal(max(0, $this->sum($order, 'new_price') - $this->sum($order, 'paid_price'))),
            'lines' => array_map(fn (array $line, int $index): array => [...$line, 'id' => $index, 'subtotal' => $line['total'], 'tax' => '0', 'image' => null],
                $row['products'], array_keys($row['products'])),
        ];
    }

    private function collect(): array
    {
        $item = self::configured();
        if (! $item) {
            return [];
        }

        return Cache::remember('kasta.orders.'.SourceIdentity::integration($item), 60, fn (): array => $this->fetch($item));
    }

    private function fetch(MarketplaceAccount $item): array
    {
        $orders = [];
        $cursor = null;
        $deadline = microtime(true) + 25;
        for ($page = 0; ; $page++) {
            if ($page >= self::MAX_PAGES || microtime(true) > $deadline) {
                throw new RuntimeException('Kasta order collection exceeds the safe limit.');
            }
            $content = $this->settings->get($item, '/api/orders/list', array_filter(['limit' => self::PAGE, 'cursor' => $cursor], fn ($value): bool => $value !== null));
            $items = $content['items'] ?? null;
            if (! is_array($items) || ! array_is_list($items)) {
                throw new RuntimeException('Invalid Kasta order collection.');
            }
            foreach ($items as $order) {
                if (! is_array($order) || ! is_scalar($order['id'] ?? null) || (string) $order['id'] === '') {
                    throw new RuntimeException('Invalid Kasta order.');
                }
                $orders[(string) $order['id']] = $order;
            }
            // An empty page with a new cursor is not the end; only remains = 0 is.
            $cursor = $content['cursor'] ?? null;
            if ((int) ($content['remains'] ?? 0) <= 0 || $cursor === null) {
                break;
            }
        }

        return array_values($orders);
    }

    private function row(array $order): array
    {
        $statuses = $this->statuses($order);
        $created = collect($statuses)->firstWhere('type', 'Created')['created_at'] ?? ($statuses[0]['created_at'] ?? null);
        if (! is_scalar($order['id'] ?? null) || $statuses === [] || ! is_string($created)) {
            throw new RuntimeException('Invalid Kasta order.');
        }
        $latest = (string) end($statuses)['type'];
        $types = array_column($statuses, 'type');
        $slug = 'kasta-'.$latest;
        $status = OrderStatuses::describe($slug);
        $client = is_array($order['client'] ?? null) ? $order['client'] : [];
        $delivery = is_array($order['delivery_properties'] ?? null) ? $order['delivery_properties'] : [];
        $products = array_map(fn (array $line): array => [
            'name' => trim(implode(' ', array_filter([MarketplaceRows::text($line['brand'] ?? null), MarketplaceRows::text($line['kind'] ?? null)]))),
            'sku' => MarketplaceRows::text($line['supplier_code'] ?? null), 'quantity' => MarketplaceRows::quantity($line['quantity'] ?? 0),
            'total' => MarketplaceRows::decimal((float) MarketplaceRows::decimal($line['paid_price'] ?? 0) * (float) ($line['quantity'] ?? 0)),
        ], $this->lines($order));
        $tracking = OrderDelivery::trackingNumber($delivery['declaration_number'] ?? null);
        $carrierType = MarketplaceRows::text($delivery['type'] ?? null);

        return [
            'statusKey' => $status['key'], 'statusTone' => $status['tone'],
            'id' => (string) $order['id'], 'number' => (string) $order['id'], 'status' => $slug,
            'currency' => 'UAH', 'total' => MarketplaceRows::decimal($this->sum($order, 'paid_price')),
            'createdAt' => MarketplaceRows::date($created),
            'customer' => trim(implode(' ', array_filter([MarketplaceRows::text($client['last_name'] ?? null), MarketplaceRows::text($client['first_name'] ?? null)]))),
            'city' => MarketplaceRows::text($order['shipping_address']['city']['name'] ?? null),
            'itemCount' => array_sum(array_column($products, 'quantity')),
            'paymentMethod' => MarketplaceRows::text($order['requested_payment_method'] ?? null),
            'shippingMethods' => $carrierType !== '' ? [$carrierType] : [],
            'paymentStatus' => $this->paidAt($order) !== null ? 'paid' : 'unrecorded',
            'source' => 'kasta', 'products' => $products,
            'carrier' => $carrierType !== '' ? OrderDelivery::carrierFrom($carrierType) : 'none',
            'deliveryStatus' => match (true) {
                (bool) preg_grep('/^(Return|Refund|MoneyRefund)/', $types) => 'returned',
                in_array('Delivered', $types, true) => 'delivered',
                in_array('AtLocation', $types, true) => 'arrived',
                in_array('SentToDelivery', $types, true) => 'in_transit',
                $tracking !== null || in_array('AnnouncedForDelivery', $types, true) => 'label_created',
                default => null,
            },
            'trackingNumber' => $tracking, 'adminUrl' => null,
            'contact' => ['email' => MarketplaceRows::text($order['shipping_address']['email'] ?? null), 'phone' => MarketplaceRows::text($client['phone'] ?? null)],
        ];
    }

    /** Statuses oldest first. */
    private function statuses(array $order): array
    {
        $statuses = array_values(array_filter(is_array($order['statuses'] ?? null) ? $order['statuses'] : [],
            fn ($status): bool => is_array($status) && is_string($status['type'] ?? null) && is_string($status['created_at'] ?? null)));
        usort($statuses, fn (array $a, array $b): int => strcmp(MarketplaceRows::date($a['created_at']), MarketplaceRows::date($b['created_at'])));

        return $statuses;
    }

    /** Paid on a completed card payment or Kasta's PaymentReceived status; cash on delivery stays unrecorded. */
    private function paidAt(array $order): ?string
    {
        $received = collect($this->statuses($order))->firstWhere('type', 'PaymentReceived');
        if ($received) {
            return MarketplaceRows::date($received['created_at']);
        }
        if (($order['card_payment_state'] ?? '') === 'complete') {
            $created = collect($this->statuses($order))->firstWhere('type', 'Created');

            return $created ? MarketplaceRows::date($created['created_at']) : null;
        }

        return null;
    }

    private function lines(array $order): array
    {
        $lines = $order['ordered_items'] ?? [];

        return is_array($lines) && array_is_list($lines) ? array_values(array_filter($lines, 'is_array')) : [];
    }

    private function sum(array $order, string $field): float
    {
        return array_sum(array_map(fn (array $line): float => (float) MarketplaceRows::decimal($line[$field] ?? 0) * (float) MarketplaceRows::quantity($line['quantity'] ?? 0), $this->lines($order)));
    }
}
