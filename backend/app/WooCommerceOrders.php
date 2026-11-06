<?php

namespace App;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use RuntimeException;

class WooCommerceOrders
{
    public function listing(array $filters): array
    {
        $mirror = app(OrderMirror::class);
        if ($mirror->enabled()) {
            $rows = array_values(array_filter($mirror->rows($filters['search'] ?? ''), function (array $row) use ($filters): bool {
                return (empty($filters['status']) || $row['status'] === $filters['status'])
                    && (empty($filters['after']) || ($row['createdAt'] && CarbonImmutable::parse($row['createdAt'])->gte(CarbonImmutable::parse($filters['after']))))
                    && (empty($filters['before']) || ($row['createdAt'] && CarbonImmutable::parse($row['createdAt'])->lte(CarbonImmutable::parse($filters['before']))));
            }));

            return [...app(OrderTable::class)->listingRows($rows, $filters), 'sync' => $mirror->metadata()];
        }

        $response = $this->request('', array_filter([
            'page' => $filters['page'] ?? 1, 'per_page' => $filters['per_page'] ?? 10,
            'search' => $filters['search'] ?? '', 'status' => $filters['status'] ?? '',
            'after' => $filters['after'] ?? '', 'before' => $filters['before'] ?? '',
            'orderby' => 'date', 'order' => 'desc',
            '_fields' => 'id,number,status,currency,total,date_created_gmt,billing,line_items',
        ], fn ($value) => $value !== ''));
        $data = $response->json();
        if (! is_array($data) || ! array_is_list($data)) {
            throw new RuntimeException('Invalid order collection.');
        }

        return [
            'orders' => array_map(fn (array $order) => $this->summary($order), $data),
            'page' => (int) ($filters['page'] ?? 1),
            'perPage' => (int) ($filters['per_page'] ?? 10),
            'statuses' => OrderStatuses::options($data),
            'total' => (int) $response->header('X-WP-Total'),
            'lastPage' => max(1, (int) $response->header('X-WP-TotalPages')),
        ];
    }

    public function overviewRows(string $after, string $before): array
    {
        $mirror = app(OrderMirror::class);
        if ($mirror->enabled()) {
            return MarketplaceRows::overview($mirror->rows(), CarbonImmutable::parse($after), CarbonImmutable::parse($before));
        }

        $rows = [];
        $deadline = microtime(true) + 20;
        for ($page = 1; $page <= 20; $page++) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('Overview deadline exceeded.');
            }
            $response = $this->request('', [
                'page' => $page, 'per_page' => 100, 'after' => $after, 'before' => $before,
                'dates_are_gmt' => true, 'orderby' => 'date', 'order' => 'asc',
                '_fields' => 'id,status,currency,total,date_created_gmt,date_paid_gmt,payment_method',
            ]);
            $data = $response->json();
            if (! is_array($data) || ! array_is_list($data)) {
                throw new RuntimeException('Invalid overview response.');
            }
            $rows = [...$rows, ...array_map(fn (array $order): array => [...$order, 'paid' => OrderEvidence::wooPayment($order) === 'paid'], $data)];
            if ($page >= max(1, (int) $response->header('X-WP-TotalPages'))) {
                return $rows;
            }
        }
        // Never silently present a partial aggregate as a complete result.
        throw new RuntimeException('Overview exceeds the safe aggregation limit.');
    }

    public function find(int $id): ?array
    {
        if (app(OrderMirror::class)->enabled()) {
            return app(OrderMirror::class)->find($id);
        }

        $response = $this->request('/'.$id, ['_fields' => 'id,number,status,currency,total,date_created_gmt,billing,shipping,line_items,payment_method,payment_method_title,date_paid_gmt,date_completed_gmt,shipping_lines,shipping_total,total_tax,discount_total'], true);
        if ($response->status() === 404) {
            return null;
        }
        $order = $response->json();
        if (! is_array($order) || ($order['id'] ?? null) !== $id) {
            throw new RuntimeException('Invalid order.');
        }

        return $this->detail($order);
    }

    /** Allowlisted, normalized detail stored in the CRM mirror. */
    public function detail(array $order): array
    {
        $paymentType = OrderTimeline::wooPaymentType($order);

        return [...$this->summary($order),
            ...app(OrderTimeline::class)->woocommerce($order, OrderStatuses::describe((string) ($order['status'] ?? ''))['key'], $paymentType),
            'billing' => $this->address($order['billing'] ?? [], true),
            'shipping' => $this->address($order['shipping'] ?? [], false),
            'paymentMethod' => (string) ($order['payment_method_title'] ?? ''),
            'paidAt' => $this->date($order['date_paid_gmt'] ?? null),
            'shippingMethods' => array_map(fn ($line) => (string) ($line['method_title'] ?? ''), $order['shipping_lines'] ?? []),
            'shippingTotal' => (string) ($order['shipping_total'] ?? '0'),
            'taxTotal' => (string) ($order['total_tax'] ?? '0'),
            'discountTotal' => (string) ($order['discount_total'] ?? '0'),
            'lines' => array_map(fn ($line) => [
                'id' => (int) ($line['id'] ?? 0), 'name' => (string) ($line['name'] ?? ''),
                'sku' => (string) ($line['sku'] ?? ''), 'quantity' => (int) ($line['quantity'] ?? 0),
                'subtotal' => (string) ($line['subtotal'] ?? '0'), 'total' => (string) ($line['total'] ?? '0'),
                'tax' => (string) ($line['total_tax'] ?? '0'),
                'image' => WooCommerceClient::validUrl($line['image']['src'] ?? null) ? $line['image']['src'] : null,
            ], $order['line_items'] ?? []),
        ];
    }

    /** Complete bounded collection for cross-page table filters and ordering. */
    public function tableRows(string $search): array
    {
        if (app(OrderMirror::class)->enabled()) {
            return app(OrderMirror::class)->rows($search);
        }

        $rows = [];
        $mapping = (array) (WooCommerceSettings::record()->settings['delivery_methods'] ?? []);
        $store = rtrim((string) app(WooCommerceClient::class)->credentials()['url'], '/');
        $deadline = microtime(true) + 20;
        for ($page = 1; $page <= 20; $page++) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('Order table deadline exceeded.');
            }
            $response = $this->request('', [
                'page' => $page, 'per_page' => 100, 'search' => $search,
                'orderby' => 'date', 'order' => 'desc',
                '_fields' => 'id,number,status,currency,total,date_created_gmt,date_paid_gmt,billing,line_items,payment_method,payment_method_title,shipping_lines,created_via,meta_data',
            ]);
            $data = $response->json();
            if (! is_array($data) || ! array_is_list($data)) {
                throw new RuntimeException('Invalid order collection.');
            }
            foreach ($data as $order) {
                $rows[] = $this->row($order);
            }
            if ($page >= max(1, (int) $response->header('X-WP-TotalPages'))) {
                return $rows;
            }
        }
        throw new RuntimeException('Order table exceeds the safe collection limit.');
    }

    /** Allowlisted order row, shared by live reads, incremental polling and webhook refresh. */
    public function row(array $order): array
    {
        $mapping = (array) (WooCommerceSettings::record()->settings['delivery_methods'] ?? []);
        $store = rtrim((string) app(WooCommerceClient::class)->credentials()['url'], '/');
        $stage = OrderStatuses::describe((string) ($order['status'] ?? ''))['key'];
        $source = 'woocommerce';
        // Only explicit sales-channel metadata is interpreted; attribution/referrers are not sales channels.
        foreach ($order['meta_data'] ?? [] as $meta) {
            if (in_array($meta['key'] ?? '', ['_order_source', 'order_source', '_marketplace', 'marketplace'], true)
                && is_string($meta['value'] ?? null)
                && preg_match('/^(woocommerce|rozetka|prom|epicentr)$/i', $meta['value'])) {
                $source = strtolower($meta['value']);
                break;
            }
        }
        if (in_array(strtolower((string) ($order['created_via'] ?? '')), ['rozetka', 'prom', 'epicentr'], true)) {
            $source = strtolower($order['created_via']);
        }

        return [...$this->summary($order),
            'contact' => ['email' => (string) ($order['billing']['email'] ?? ''), 'phone' => (string) ($order['billing']['phone'] ?? '')],
            'paymentMethod' => (string) ($order['payment_method_title'] ?? ''),
            'shippingMethods' => array_values(array_map(fn ($line) => (string) ($line['method_title'] ?? ''), $order['shipping_lines'] ?? [])),
            'paymentStatus' => OrderEvidence::wooPayment($order),
            'source' => $source,
            'carrier' => OrderDelivery::wooCarrier($order['shipping_lines'] ?? [], $mapping),
            'deliveryStatus' => OrderDelivery::wooStatus($stage),
            // Waybills are created in KeyCRM and are not stored on the WooCommerce order.
            'trackingNumber' => null,
            // HPOS order editor in the store's own admin; the CRM only links to it.
            'adminUrl' => WooCommerceClient::validUrl($store) ? $store.'/wp-admin/admin.php?page=wc-orders&action=edit&id='.(int) ($order['id'] ?? 0) : null,
            'products' => array_values(array_map(fn ($line) => [
                'name' => (string) ($line['name'] ?? ''), 'sku' => (string) ($line['sku'] ?? ''),
                'quantity' => (int) ($line['quantity'] ?? 0), 'total' => (string) ($line['total'] ?? '0'),
            ], $order['line_items'] ?? [])),
        ];
    }

    private function request(string $suffix, array $query, bool $allowMissing = false): Response
    {
        return app(WooCommerceClient::class)->get('orders'.$suffix, $query, $allowMissing);
    }

    private function summary(array $order): array
    {
        $status = OrderStatuses::describe((string) ($order['status'] ?? ''));

        return [
            'statusKey' => $status['key'], 'statusTone' => $status['tone'],
            'id' => (int) ($order['id'] ?? 0), 'number' => (string) ($order['number'] ?? $order['id'] ?? ''),
            'status' => (string) ($order['status'] ?? ''), 'currency' => (string) ($order['currency'] ?? ''),
            'total' => (string) ($order['total'] ?? '0'), 'createdAt' => $this->date($order['date_created_gmt'] ?? null),
            'customer' => trim(($order['billing']['first_name'] ?? '').' '.($order['billing']['last_name'] ?? '')),
            'city' => (string) ($order['billing']['city'] ?? ''),
            'itemCount' => array_sum(array_map(fn ($line) => (int) ($line['quantity'] ?? 0), $order['line_items'] ?? [])),
        ];
    }

    private function address(array $data, bool $contact): array
    {
        $keys = ['first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country'];
        if ($contact) {
            $keys = [...$keys, 'email', 'phone'];
        }

        return array_intersect_key($data, array_flip($keys));
    }

    private function date(?string $date): ?string
    {
        return $date ? $date.'Z' : null;
    }
}
