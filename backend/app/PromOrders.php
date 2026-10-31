<?php

namespace App;

use App\Models\MarketplaceConnection;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Read-only Prom.ua orders (GET only); the CRM never changes Prom statuses, refunds or receipts. */
class PromOrders implements MarketplaceOrders
{
    /** Connections with a saved token; none means Prom simply contributes no orders. */
    public function connections(): Collection
    {
        return MarketplaceConnection::where('provider', 'prom')->whereNotNull('api_key')->orderBy('id')->get();
    }

    /** Revision fingerprint for caches built from Prom data. */
    public function identity(): string
    {
        return $this->connections()->map(fn (MarketplaceConnection $c): string => $c->id.':'.$c->revision)->implode(',');
    }

    /** Order-table rows across all Prom accounts; throws rather than return a partial collection. */
    public function tableRows(string $search): array
    {
        $rows = [];
        foreach ($this->connections() as $connection) {
            foreach ($this->collect($connection) as $order) {
                $rows[] = $this->row($connection, $order);
            }
        }
        $search = trim($search);

        return $search === '' ? $rows : array_values(array_filter($rows, fn (array $row): bool => mb_stripos(implode(' ', [
            $row['number'], $row['customer'], (string) $row['trackingNumber'], ...array_column($row['products'], 'name'), ...array_column($row['products'], 'sku'),
        ]), $search) !== false));
    }

    /** Rows shaped like the WooCommerce overview fields so OrderOverview aggregates both sources alike. */
    public function overviewRows(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $rows = [];
        foreach ($this->connections() as $connection) {
            foreach ($this->collect($connection) as $order) {
                $row = $this->row($connection, $order);
                $created = CarbonImmutable::parse($row['createdAt']);
                if ($created->lt($start) || $created->gt($end)) {
                    continue;
                }
                $rows[] = ['status' => $row['status'], 'currency' => $row['currency'], 'total' => $row['total'],
                    'date_created_gmt' => $created->utc()->format('Y-m-d\TH:i:s'),
                    'date_paid_gmt' => $this->paidAt($order) ? CarbonImmutable::parse($this->paidAt($order))->utc()->format('Y-m-d\TH:i:s') : null,
                    'paid' => $this->isPaid($order)];
            }
        }

        return $rows;
    }

    public function find(int $connectionId, int $id): ?array
    {
        $connection = $this->connections()->firstWhere('id', $connectionId);
        if (! $connection) {
            return null;
        }
        $response = $this->request($connection, (string) $id, [], 12, true);
        if ($response->status() === 404) {
            return null;
        }
        $order = $response->json('order');
        if (! is_array($order) || ($order['id'] ?? null) !== $id) {
            throw new RuntimeException('Invalid order.');
        }
        $row = $this->row($connection, $order);
        $recipient = is_array($order['delivery_recipient'] ?? null) ? $order['delivery_recipient'] : [];

        return [...$row, ...app(OrderTimeline::class)->prom($order, $row['trackingNumber'], $row['carrier'], $row['deliveryStatus']),
            'billing' => array_filter([
                'first_name' => (string) ($order['client_first_name'] ?? ''), 'last_name' => (string) ($order['client_last_name'] ?? ''),
                'email' => (string) ($order['email'] ?? ''), 'phone' => (string) ($order['phone'] ?? ''),
            ]),
            'shipping' => array_filter([
                'first_name' => (string) ($recipient['first_name'] ?? ''), 'last_name' => (string) ($recipient['last_name'] ?? ''),
                'address_1' => (string) ($order['delivery_address'] ?? ''),
            ]),
            'paidAt' => $this->paidAt($order),
            'shippingTotal' => $this->decimal($order['delivery_cost'] ?? 0),
            'taxTotal' => '0', 'discountTotal' => '0',
            'lines' => array_values(array_map(fn (array $product, int $index): array => [
                'id' => $index, 'name' => (string) ($product['name'] ?? ''), 'sku' => (string) ($product['sku'] ?? ''),
                'quantity' => $this->quantity($product['quantity'] ?? 0),
                'subtotal' => $this->money($product['total_price'] ?? null)[0], 'total' => $this->money($product['total_price'] ?? null)[0], 'tax' => '0',
                'image' => WooCommerceClient::validUrl($product['image'] ?? null) ? $product['image'] : null,
            ], $order['products'], array_keys($order['products']))),
        ];
    }

    /** Every cursor page (newest first) within a bounded time and page budget. */
    private function collect(MarketplaceConnection $connection): array
    {
        $orders = [];
        $cursor = null;
        $deadline = microtime(true) + 20;
        for ($page = 0; $page < 20; $page++) {
            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) {
                throw new RuntimeException('Prom order collection deadline exceeded.');
            }
            $query = ['limit' => 100];
            if ($cursor !== null) {
                $query['last_id'] = $cursor;
            }
            $data = $this->request($connection, 'list', $query, min(12, $remaining))->json('orders');
            if (! is_array($data) || ! array_is_list($data)) {
                throw new RuntimeException('Invalid Prom order collection.');
            }
            foreach ($data as $order) {
                if (! is_int($order['id'] ?? null) || ($cursor !== null && $order['id'] > $cursor)) {
                    throw new RuntimeException('Invalid Prom order cursor.');
                }
                $orders[$order['id']] = $order;
            }
            if (count($data) < 100) {
                return array_values($orders);
            }
            // last_id is inclusive ("no higher than"), so step below the smallest id already read.
            $cursor = min(array_column($data, 'id')) - 1;
        }
        throw new RuntimeException('Prom order collection exceeds the safe limit.');
    }

    private function request(MarketplaceConnection $connection, string $suffix, array $query = [], float $timeout = 12, bool $allowMissing = false): Response
    {
        $key = $connection->api_key;
        if (! is_string($key) || trim($key) === '') {
            throw new RuntimeException('Missing credential.');
        }
        $response = Http::acceptJson()->withToken($key)->connectTimeout(min(5, $timeout))->timeout($timeout)
            ->withOptions(['allow_redirects' => false, 'verify' => true])
            ->get('https://my.prom.ua/api/v1/orders/'.$suffix, $query);
        if (! $response->successful() && ! ($allowMissing && $response->status() === 404)) {
            throw new RuntimeException('Prom orders unavailable.');
        }

        return $response;
    }

    private function row(MarketplaceConnection $connection, array $order): array
    {
        if (! is_int($order['id'] ?? null) || $order['id'] < 1 || ! is_array($order['products'] ?? null) || empty($order['date_created'])) {
            throw new RuntimeException('Invalid Prom order.');
        }
        // Prefixed slugs keep Prom stages apart from WooCommerce slugs such as "pending".
        $slug = 'prom-'.preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($order['status'] ?? '')));
        $status = OrderStatuses::describe($slug);
        [$total, $currency] = $this->money($order['full_price'] ?? $order['price'] ?? null);
        $products = array_values(array_map(fn (array $product): array => [
            'name' => (string) ($product['name'] ?? ''), 'sku' => (string) ($product['sku'] ?? ''),
            'quantity' => $this->quantity($product['quantity'] ?? 0), 'total' => $this->lineTotal($product['total_price'] ?? null),
        ], $order['products']));

        return [
            'statusKey' => $status['key'], 'statusTone' => $status['tone'],
            'id' => $order['id'], 'number' => (string) $order['id'], 'status' => $slug,
            'currency' => $currency, 'total' => $total,
            'createdAt' => CarbonImmutable::parse($order['date_created'])->utc()->toIso8601String(),
            'customer' => trim(($order['client_first_name'] ?? '').' '.($order['client_last_name'] ?? '')),
            'city' => '', 'itemCount' => array_sum(array_column($products, 'quantity')),
            'paymentMethod' => (string) ($order['payment_option']['name'] ?? ''),
            'shippingMethods' => isset($order['delivery_option']['name']) ? [(string) $order['delivery_option']['name']] : [],
            'paymentStatus' => $this->isPaid($order) ? 'paid' : 'unrecorded',
            'source' => 'prom', 'account' => $connection->id, 'products' => $products,
            'carrier' => OrderDelivery::promCarrier($order), 'deliveryStatus' => OrderDelivery::promStatus($order),
            'trackingNumber' => OrderDelivery::trackingNumber($order['delivery_provider_data']['declaration_number'] ?? null),
            'adminUrl' => 'https://my.prom.ua/cms/order/edit/'.$order['id'],
            'contact' => ['email' => (string) ($order['email'] ?? ''), 'phone' => (string) ($order['phone'] ?? '')],
        ];
    }

    /**
     * Paid only on an explicit money record: Prom's own payment, or the carrier confirming collected
     * cash on delivery (Nova Poshta "delivered_cash_received"). Delivery alone never implies payment.
     */
    private function isPaid(array $order): bool
    {
        return $this->paidAt($order) !== null
            || (($order['delivery_provider_data']['unified_status'] ?? null) === 'delivered_cash_received');
    }

    /** Timestamp of Prom's own payment record; cash-on-delivery collections carry no payment time. */
    private function paidAt(array $order): ?string
    {
        $payment = $order['payment_data'] ?? null;
        if (! is_array($payment) || ! in_array($payment['status'] ?? '', ['paid', 'paid_out'], true) || empty($payment['status_modified'])) {
            return null;
        }

        return CarbonImmutable::parse($payment['status_modified'])->utc()->toIso8601String();
    }

    /**
     * Prom returns totals as display strings such as "1 870 грн" or "685,50 грн". Only that exact
     * hryvnia shape is accepted; anything else fails the Prom collection instead of guessing a value.
     */
    /** A line amount for reports; an unrecognised one counts as zero instead of failing the whole order list. */
    private function lineTotal(mixed $value): string
    {
        try {
            return $this->money($value)[0];
        } catch (RuntimeException) {
            return '0';
        }
    }

    private function money(mixed $value): array
    {
        if (! is_string($value) || ! preg_match('/^(\d{1,3}(?:[ \x{00A0}\x{202F}]\d{3})*|\d+)(?:[.,](\d{1,2}))?[ \x{00A0}]?грн\.?$/uD', trim($value), $parts)) {
            throw new RuntimeException('Unrecognised Prom amount.');
        }
        $whole = preg_replace('/\D/u', '', $parts[1]);

        return [$whole.'.'.str_pad($parts[2] ?? '', 2, '0'), 'UAH'];
    }

    private function decimal(mixed $value): string
    {
        if (! is_numeric($value) || (float) $value < 0) {
            throw new RuntimeException('Invalid Prom amount.');
        }

        return number_format((float) $value, 2, '.', '');
    }

    private function quantity(mixed $value): int|float
    {
        if (! is_numeric($value) || (float) $value < 0 || ! is_finite((float) $value)) {
            throw new RuntimeException('Invalid Prom quantity.');
        }

        return $value + 0;
    }
}
