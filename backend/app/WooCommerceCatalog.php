<?php

namespace App;

use Illuminate\Support\Facades\Cache;
use RuntimeException;

/** Read-only product, stock, image and variation mirror of the WooCommerce catalog. */
class WooCommerceCatalog
{
    private const FIELDS = 'id,name,sku,type,status,price,regular_price,sale_price,stock_status,manage_stock,stock_quantity,categories,images,variations,permalink,date_modified_gmt';

    public function __construct(private readonly WooCommerceClient $client) {}

    public function listing(array $filters): array
    {
        $response = $this->client->get('products', array_filter([
            'page' => $filters['page'] ?? 1, 'per_page' => $filters['per_page'] ?? 20,
            'search' => $filters['search'] ?? '', 'stock_status' => $filters['stock_status'] ?? '',
            'type' => $filters['type'] ?? '', 'orderby' => 'title', 'order' => 'asc', '_fields' => self::FIELDS,
        ], fn ($value) => $value !== ''));
        $data = $response->json();
        if (! is_array($data) || ! array_is_list($data)) {
            throw new RuntimeException('Invalid product collection.');
        }

        return ['products' => array_map(fn (array $product) => $this->product($product), $data), 'currency' => $this->currency(),
            'page' => (int) ($filters['page'] ?? 1), 'perPage' => (int) ($filters['per_page'] ?? 20),
            'total' => (int) $response->header('X-WP-Total'), 'lastPage' => max(1, (int) $response->header('X-WP-TotalPages'))];
    }

    /** Simple and variable products whose stock is out, on backorder or at the threshold; cached for five minutes. */
    public function lowStock(int $threshold = 5): array
    {
        return Cache::remember('woocommerce.low-stock.'.hash('sha256', (string) $this->client->credentials()['url']), 300, function () use ($threshold): array {
            $items = [];
            for ($page = 1; $page <= 10; $page++) {
                $response = $this->client->get('products', ['page' => $page, 'per_page' => 100, 'status' => 'publish',
                    '_fields' => 'id,name,sku,stock_status,manage_stock,stock_quantity']);
                $data = $response->json();
                if (! is_array($data) || ! array_is_list($data)) {
                    throw new RuntimeException('Invalid product collection.');
                }
                foreach ($data as $row) {
                    $quantity = isset($row['stock_quantity']) ? (int) $row['stock_quantity'] : null;
                    $status = (string) ($row['stock_status'] ?? '');
                    if ($status === 'outofstock' || $status === 'onbackorder' || (($row['manage_stock'] ?? false) && $quantity !== null && $quantity <= $threshold)) {
                        $items[] = ['id' => (int) $row['id'], 'name' => (string) ($row['name'] ?? ''), 'sku' => (string) ($row['sku'] ?? ''),
                            'stockStatus' => $status, 'stockQuantity' => $quantity];
                    }
                }
                if ($page >= max(1, (int) $response->header('X-WP-TotalPages'))) {
                    break;
                }
            }
            usort($items, fn (array $a, array $b): int => ($a['stockQuantity'] ?? -1) <=> ($b['stockQuantity'] ?? -1));

            return $items;
        });
    }

    public function find(int $id): ?array
    {
        $response = $this->client->get('products/'.$id, ['_fields' => self::FIELDS], true);
        $product = $response->status() === 404 ? null : $response->json();
        if ($product === null) {
            return null;
        }
        if (! is_array($product) || ($product['id'] ?? null) !== $id) {
            throw new RuntimeException('Invalid product.');
        }
        $variations = [];
        if (($product['type'] ?? '') === 'variable') {
            // Bounded: WooCommerce allows up to 100 per page; larger variable products are flagged, not truncated silently.
            $rows = $this->client->get('products/'.$id.'/variations', ['per_page' => 100,
                '_fields' => 'id,sku,price,regular_price,sale_price,stock_status,manage_stock,stock_quantity,attributes,image'])->json() ?: [];
            $variations = array_map(fn (array $row) => [...$this->stock($row),
                'id' => (int) ($row['id'] ?? 0), 'sku' => (string) ($row['sku'] ?? ''),
                'attributes' => array_map(fn ($attribute) => ['name' => (string) ($attribute['name'] ?? ''), 'option' => (string) ($attribute['option'] ?? '')], $row['attributes'] ?? []),
                'image' => $this->image($row['image'] ?? null),
            ], $rows);
        }

        return [...$this->product($product), 'currency' => $this->currency(), 'variations' => $variations];
    }

    /** Store currency changes rarely; it is cached so listings stay one store request. */
    private function currency(): string
    {
        return Cache::remember('woocommerce.currency', 3600, function (): string {
            $value = $this->client->get('settings/general/woocommerce_currency', ['_fields' => 'value'])->json('value');

            return is_string($value) && preg_match('/^[A-Z]{3}$/', $value) ? $value : '';
        });
    }

    private function product(array $product): array
    {
        return [...$this->stock($product),
            'id' => (int) ($product['id'] ?? 0), 'name' => (string) ($product['name'] ?? ''), 'sku' => (string) ($product['sku'] ?? ''),
            'type' => (string) ($product['type'] ?? ''), 'status' => (string) ($product['status'] ?? ''),
            'categories' => array_values(array_map(fn ($category) => (string) ($category['name'] ?? ''), $product['categories'] ?? [])),
            'images' => array_values(array_filter(array_map(fn ($image) => $this->image($image), $product['images'] ?? []))),
            'variationCount' => count($product['variations'] ?? []),
            'permalink' => (string) ($product['permalink'] ?? ''),
            'modifiedAt' => ! empty($product['date_modified_gmt']) ? $product['date_modified_gmt'].'Z' : null];
    }

    private function stock(array $row): array
    {
        return ['price' => (string) ($row['price'] ?? ''), 'regularPrice' => (string) ($row['regular_price'] ?? ''),
            'salePrice' => (string) ($row['sale_price'] ?? ''), 'stockStatus' => (string) ($row['stock_status'] ?? ''),
            'manageStock' => (bool) ($row['manage_stock'] ?? false),
            'stockQuantity' => isset($row['stock_quantity']) ? (int) $row['stock_quantity'] : null];
    }

    /** Only https image URLs with alt text are passed to the browser. */
    private function image(mixed $image): ?array
    {
        $src = is_array($image) ? (string) ($image['src'] ?? '') : '';

        return WooCommerceClient::validUrl($src) ? ['src' => $src, 'alt' => (string) ($image['alt'] ?? '')] : null;
    }
}
