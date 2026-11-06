<?php

namespace App;

use App\Models\MarketplaceAccount;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Read-only EVA Merchant API orders (GET only). The list has no product lines, so each order's detail is read once
 * and cached until EVA reports a newer `updated` time. Status ids: 1 new, 11 confirmed by seller, 12 confirmed by
 * buyer (has a waybill), 5 shipped, 7 delivered, 9/10 cancelled by buyer/seller.
 */
class EvaOrders implements MarketplaceOrders
{
    private const PAGE = 100;

    private const MAX_PAGES = 50;

    public function __construct(private EvaSettings $settings) {}

    public static function configured(): ?MarketplaceAccount
    {
        $item = MarketplaceAccount::find('eva');

        return $item && app(EvaSettings::class)->configured($item) ? $item : null;
    }

    public function identity(): string
    {
        $item = self::configured();

        return $item ? 'eva:'.$item->revision : '';
    }

    public function tableRows(string $search): array
    {
        $rows = array_map(fn (array $order): array => $this->row($order), $this->collect());

        return MarketplaceRows::search($rows, $search);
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
        // The list already holds each order merged with its detail (the same data the table shows); read EVA only for an order not in it.
        $order = collect($this->collect())->first(fn (array $order): bool => $order['id'] === $id)
            ?? ($this->settings->get($item, '/orders/'.rawurlencode($id))['data'] ?? null);
        if (! is_array($order) || MarketplaceRows::text($order['id'] ?? null) !== $id) {
            return null;
        }
        $row = $this->row($order);
        $customer = is_array($order['customer'] ?? null) ? $order['customer'] : [];
        $recipient = is_array($order['recipient'] ?? null) ? $order['recipient'] : (is_array($order['shipping']['recipient'] ?? null) ? $order['shipping']['recipient'] : []);
        $shippingPrice = $order['shipping']['price'] ?? null;

        return [...$row, ...app(OrderTimeline::class)->marketplace($row, $this->paymentType($order)),
            'billing' => array_filter(['first_name' => MarketplaceRows::text($customer['first_name'] ?? null), 'last_name' => MarketplaceRows::text($customer['last_name'] ?? null),
                'email' => MarketplaceRows::text($customer['email'] ?? null), 'phone' => MarketplaceRows::text($customer['phone'] ?? null)]),
            'shipping' => array_filter(['first_name' => MarketplaceRows::text($recipient['first_name'] ?? null), 'last_name' => MarketplaceRows::text($recipient['last_name'] ?? null),
                'phone' => MarketplaceRows::text($recipient['phone'] ?? null), 'city' => $row['city'], 'address_1' => $this->address($order)]),
            'paidAt' => $row['paymentStatus'] === 'paid' ? $row['createdAt'] : null,
            'shippingTotal' => is_numeric($shippingPrice) && (float) $shippingPrice >= 0 ? MarketplaceRows::decimal($shippingPrice) : '0.00',
            'taxTotal' => '0', 'discountTotal' => '0',
            'lines' => array_map(fn (array $line, int $index): array => [...$line, 'id' => $index, 'subtotal' => $line['total'], 'tax' => '0', 'image' => null],
                $row['products'], array_keys($row['products'])),
        ];
    }

    /** Every page of orders (cached one minute per account revision), each with its cached detail. */
    private function collect(): array
    {
        $item = self::configured();
        if (! $item) {
            return [];
        }

        return Cache::remember('eva.orders.'.SourceIdentity::integration($item), 60, fn (): array => $this->fetch($item));
    }

    private function fetch(MarketplaceAccount $item): array
    {
        $orders = [];
        $deadline = microtime(true) + 25;
        for ($page = 0; ; $page++) {
            if ($page >= self::MAX_PAGES || microtime(true) > $deadline) {
                throw new RuntimeException('EVA order collection exceeds the safe limit.');
            }
            $content = $this->settings->get($item, '/orders', ['limit' => self::PAGE, 'offset' => $page * self::PAGE]);
            $data = $content['data'] ?? null;
            if (! is_array($data) || ! array_is_list($data)) {
                throw new RuntimeException('Invalid EVA order collection.');
            }
            foreach ($data as $order) {
                if (! is_array($order) || ! is_string($order['id'] ?? null) || $order['id'] === '') {
                    throw new RuntimeException('Invalid EVA order.');
                }
                $orders[$order['id']] = $order;
            }
            $count = (int) ($content['pagination']['count'] ?? 0);
            if (count($data) < self::PAGE || ($page + 1) * self::PAGE >= $count) {
                break;
            }
        }

        return array_values(array_map(fn (array $order): array => $this->withDetail($item, $order, $deadline), $orders));
    }

    /** Product lines, waybill and shipping come only from the order detail; cached per order and `updated` time. */
    private function withDetail(MarketplaceAccount $item, array $order, float $deadline): array
    {
        $key = 'eva.order.'.SourceIdentity::integration($item).'.'.$order['id'].'.'.md5((string) ($order['updated'] ?? ''));
        $detail = Cache::get($key);
        if (! is_array($detail) && microtime(true) < $deadline) {
            $detail = $this->settings->get($item, '/orders/'.rawurlencode($order['id']))['data'] ?? null;
            if (is_array($detail)) {
                Cache::put($key, $detail, now()->addDays(30));
            }
        }

        return is_array($detail) ? [...$order, ...$detail] : $order;
    }

    private function row(array $order): array
    {
        if (! is_string($order['id'] ?? null) || ! is_numeric($order['status'] ?? null) || empty($order['created'])) {
            throw new RuntimeException('Invalid EVA order.');
        }
        $code = (int) $order['status'];
        $slug = 'eva-'.$code;
        $status = OrderStatuses::describe($slug);
        $customer = is_array($order['customer'] ?? null) ? $order['customer'] : [];
        $items = is_array($order['items'] ?? null) && array_is_list($order['items']) ? array_filter($order['items'], 'is_array') : [];
        $products = array_values(array_map(fn (array $line): array => [
            'name' => MarketplaceRows::text($line['name'] ?? null), 'sku' => MarketplaceRows::text($line['article'] ?? null),
            'quantity' => MarketplaceRows::quantity($line['quantity'] ?? 0),
            'total' => MarketplaceRows::decimal((float) MarketplaceRows::decimal($line['price'] ?? 0) * (float) ($line['quantity'] ?? 0)),
        ], $items));
        $tracking = OrderDelivery::trackingNumber($order['tracking_number'] ?? null);
        $method = MarketplaceRows::text($order['shipping']['method'] ?? null);
        $payment = is_array($order['payment'] ?? null) ? $order['payment'] : [];

        return [
            'statusKey' => $status['key'], 'statusTone' => $status['tone'],
            'id' => $order['id'], 'number' => $order['id'], 'status' => $slug,
            'currency' => 'UAH', 'total' => MarketplaceRows::decimal($order['price'] ?? null),
            'createdAt' => MarketplaceRows::date($order['created']),
            'customer' => trim(implode(' ', array_filter([MarketplaceRows::text($customer['last_name'] ?? null), MarketplaceRows::text($customer['first_name'] ?? null)]))),
            'city' => $this->city($order),
            'itemCount' => array_sum(array_column($products, 'quantity')),
            'paymentMethod' => MarketplaceRows::text($payment['method'] ?? null),
            'shippingMethods' => $method !== '' ? [$method] : [],
            // Card payments (LiqPay) are paid once EVA authorizes them. EVA keeps cash on delivery "pending" forever,
            // so a delivered order (status 7) counts as collected.
            'paymentStatus' => $code === 7 || (($payment['status'] ?? '') === 'authorized' && ($payment['method'] ?? '') !== 'cash_on_delivery') ? 'paid' : 'unrecorded',
            'source' => 'eva', 'products' => $products,
            'carrier' => $method !== '' ? OrderDelivery::carrierFrom($method) : 'none',
            'deliveryStatus' => match (true) {
                $code === 7 => 'delivered', $code === 5 => 'in_transit', $tracking !== null => 'label_created', default => null,
            },
            'trackingNumber' => $tracking, 'adminUrl' => null,
            'contact' => ['email' => MarketplaceRows::text($customer['email'] ?? null), 'phone' => MarketplaceRows::text($customer['phone'] ?? null)],
        ];
    }

    private function city(array $order): string
    {
        $address = $order['shipping']['address'] ?? null;

        return is_array($address) ? MarketplaceRows::text($address['city'] ?? $address['city_name'] ?? null) : '';
    }

    private function address(array $order): string
    {
        $address = $order['shipping']['address'] ?? null;
        if (! is_array($address)) {
            return MarketplaceRows::text($address);
        }

        return MarketplaceRows::text($address['warehouse'] ?? $address['warehouse_name'] ?? $address['address'] ?? $address['street'] ?? null);
    }

    private function paymentType(array $order): string
    {
        return match (MarketplaceRows::text($order['payment']['method'] ?? null)) {
            'cash_on_delivery' => 'cash_on_delivery', '' => 'other', default => 'card',
        };
    }
}
