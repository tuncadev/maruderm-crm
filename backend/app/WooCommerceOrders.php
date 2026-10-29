<?php

namespace App;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class WooCommerceOrders
{
    public function listing(array $filters): array
    {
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
        $rows = [];
        $deadline = microtime(true) + 20;
        for ($page = 1; $page <= 20; $page++) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('Overview deadline exceeded.');
            }
            $response = $this->request('', [
                'page' => $page, 'per_page' => 100, 'after' => $after, 'before' => $before,
                'dates_are_gmt' => true, 'orderby' => 'date', 'order' => 'asc',
                '_fields' => 'id,status,currency,total,date_created_gmt,date_paid_gmt',
            ]);
            $data = $response->json();
            if (! is_array($data) || ! array_is_list($data)) {
                throw new RuntimeException('Invalid overview response.');
            }
            $rows = [...$rows, ...$data];
            if ($page >= max(1, (int) $response->header('X-WP-TotalPages'))) {
                return $rows;
            }
        }
        // Never silently present a partial aggregate as a complete result.
        throw new RuntimeException('Overview exceeds the safe aggregation limit.');
    }

    public function find(int $id): ?array
    {
        $response = $this->request('/'.$id, ['_fields' => 'id,number,status,currency,total,date_created_gmt,billing,shipping,line_items,payment_method_title,date_paid_gmt,shipping_lines,shipping_total,total_tax,discount_total'], true);
        if ($response->status() === 404) {
            return null;
        }
        $order = $response->json();
        if (! is_array($order) || ($order['id'] ?? null) !== $id) {
            throw new RuntimeException('Invalid order.');
        }

        return [...$this->summary($order),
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
            ], $order['line_items'] ?? []),
        ];
    }

    /** Complete bounded collection for cross-page table filters and ordering. */
    public function tableRows(string $search): array
    {
        $rows = [];
        $deadline = microtime(true) + 20;
        for ($page = 1; $page <= 20; $page++) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('Order table deadline exceeded.');
            }
            $response = $this->request('', [
                'page' => $page, 'per_page' => 100, 'search' => $search,
                'orderby' => 'date', 'order' => 'desc',
                '_fields' => 'id,number,status,currency,total,date_created_gmt,date_paid_gmt,billing,line_items,payment_method_title,shipping_lines,created_via,meta_data',
            ]);
            $data = $response->json();
            if (! is_array($data) || ! array_is_list($data)) {
                throw new RuntimeException('Invalid order collection.');
            }
            foreach ($data as $order) {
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
                $rows[] = [...$this->summary($order),
                    'paymentMethod' => (string) ($order['payment_method_title'] ?? ''),
                    'shippingMethods' => array_values(array_map(fn ($line) => (string) ($line['method_title'] ?? ''), $order['shipping_lines'] ?? [])),
                    'paymentStatus' => $stage === 'refunded' ? 'refunded' : (! empty($order['date_paid_gmt']) || $stage === 'paid' ? 'paid' : 'unrecorded'),
                    'source' => $source,
                    'products' => array_values(array_map(fn ($line) => [
                        'name' => (string) ($line['name'] ?? ''), 'sku' => (string) ($line['sku'] ?? ''),
                        'quantity' => (int) ($line['quantity'] ?? 0),
                    ], $order['line_items'] ?? [])),
                ];
            }
            if ($page >= max(1, (int) $response->header('X-WP-TotalPages'))) {
                return $rows;
            }
        }
        throw new RuntimeException('Order table exceeds the safe collection limit.');
    }

    private function request(string $suffix, array $query, bool $allowMissing = false): Response
    {
        $base = config('services.woocommerce.url');
        $key = config('services.woocommerce.key');
        $secret = config('services.woocommerce.secret');
        $parts = is_string($base) ? parse_url($base) : false;
        if (! $parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || ! is_string($key) || ! str_starts_with($key, 'ck_')
            || ! is_string($secret) || ! str_starts_with($secret, 'cs_')) {
            throw new RuntimeException('Order connection is not configured.');
        }
        // Never follow a redirect carrying the store's Basic authentication credentials.
        $response = Http::acceptJson()->withBasicAuth($key, $secret)
            ->connectTimeout(3)->timeout(15)->withOptions(['allow_redirects' => false])
            ->get(rtrim($base, '/').'/wp-json/wc/v3/orders'.$suffix, $query);
        if (! $response->successful() && ! ($allowMissing && $response->status() === 404)) {
            // Do not throw the upstream response: its body/URL can contain private data.
            throw new RuntimeException('Order connection failed.');
        }

        return $response;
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
