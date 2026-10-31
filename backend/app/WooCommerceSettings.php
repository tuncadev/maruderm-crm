<?php

namespace App;

use App\Models\StoreIntegration;
use Illuminate\Contracts\Encryption\DecryptException;
use Throwable;

/** Root-managed WooCommerce connection: DTO, read-only probes and live store options. */
class WooCommerceSettings
{
    public const SYNC = ['products', 'stock', 'prices', 'images', 'variations'];

    public const WEBHOOKS = ['order_status', 'stock'];

    public const PAYMENT_TYPES = ['card', 'cash_on_delivery', 'bank_transfer', 'other'];

    public const DELIVERY_TYPES = ['nova_poshta', 'ukrposhta', 'courier', 'pickup', 'other'];

    /** Owner request 2026-10-31: stock at or below this many units (but above zero) counts as low stock. */
    public const LOW_STOCK_DEFAULT = 2;

    public const BANK_FIELDS = ['account_name', 'bank_name', 'account_number', 'iban', 'bic', 'country_code'];

    public function __construct(private readonly WooCommerceClient $client) {}

    public static function record(): StoreIntegration
    {
        return StoreIntegration::firstOrNew(['provider' => 'woocommerce'], ['revision' => 0, 'status' => 'not_tested']);
    }

    public static function defaults(): array
    {
        return ['order_source' => '', 'api_version' => 'wc/v3', 'low_stock_threshold' => self::LOW_STOCK_DEFAULT, 'sync' => array_fill_keys(self::SYNC, true),
            'webhooks' => array_fill_keys(self::WEBHOOKS, false), 'payment_methods' => [], 'delivery_methods' => []];
    }

    public function dto(StoreIntegration $item): array
    {
        $settings = array_replace_recursive(self::defaults(), $item->settings ?? []);
        $credentials = $this->client->credentials();
        try {
            $key = $item->consumer_key;
            $bank = $item->bank_accounts ?? [];
        } catch (DecryptException) {
            $key = null;
            $bank = [];
        }

        return ['storeUrl' => $item->store_url ?? '', 'hasKey' => $item->getRawOriginal('consumer_key') !== null,
            'keyPreview' => $key ? substr($key, 0, 6).'••••••••'.substr($key, -4) : null,
            'hasSecret' => $item->getRawOriginal('consumer_secret') !== null,
            'hasWebhookSecret' => $item->getRawOriginal('webhook_secret') !== null,
            'hasBridgeKey' => $item->getRawOriginal('bridge_key') !== null,
            'source' => $credentials['source'],
            'settings' => $settings, 'bankAccounts' => array_values($bank),
            'status' => $item->status ?? 'not_tested', 'checks' => $item->checks ?? [],
            'checkedAt' => $item->checked_at?->toIso8601String(), 'revision' => (int) $item->revision];
    }

    /** Bounded GET probes of every area the CRM reads. */
    public function test(): array
    {
        $checks = [];
        foreach (['orders' => 'orders', 'products' => 'products', 'payments' => 'payment_gateways', 'shipping' => 'shipping/zones'] as $scope => $path) {
            try {
                $response = $this->client->get($path, $scope === 'orders' || $scope === 'products' ? ['per_page' => 1, '_fields' => 'id'] : ['_fields' => 'id']);
                $checks[$scope] = is_array($response->json()) ? 'available' : 'invalid_response';
            } catch (Throwable $error) {
                $checks[$scope] = match ($error->getCode()) {
                    401 => 'rejected', 403 => 'forbidden', 429 => 'rate_limited', 0 => 'unavailable', default => 'unavailable',
                };
            }
        }
        $available = count(array_filter($checks, fn ($check) => $check === 'available'));
        $status = $available === count($checks) ? 'connected' : ($available ? 'partial' : (in_array('rejected', $checks, true) ? 'rejected' : 'unavailable'));

        return ['status' => $status, 'checks' => $checks];
    }

    /** Payment gateways and shipping methods for the mapping tables; secrets in gateway settings never leave this method. */
    public function storeOptions(): array
    {
        $gateways = array_values(array_map(fn (array $gateway) => [
            'id' => (string) ($gateway['id'] ?? ''), 'title' => (string) ($gateway['title'] ?? ''),
            'methodTitle' => (string) ($gateway['method_title'] ?? ''), 'enabled' => (bool) ($gateway['enabled'] ?? false),
        ], $this->client->get('payment_gateways', ['_fields' => 'id,title,method_title,enabled'])->json() ?: []));
        $shipping = [];
        foreach ($this->client->get('shipping/zones', ['_fields' => 'id,name'])->json() ?: [] as $zone) {
            $zoneId = (int) ($zone['id'] ?? 0);
            foreach ($this->client->get('shipping/zones/'.$zoneId.'/methods', ['_fields' => 'instance_id,method_id,title,enabled'])->json() ?: [] as $method) {
                $shipping[] = ['id' => (string) ($method['method_id'] ?? '').':'.(int) ($method['instance_id'] ?? 0),
                    'methodId' => (string) ($method['method_id'] ?? ''), 'title' => (string) ($method['title'] ?? ''),
                    'zone' => (string) ($zone['name'] ?? ''), 'enabled' => (bool) ($method['enabled'] ?? false)];
            }
        }

        return ['paymentMethods' => $gateways, 'deliveryMethods' => $shipping];
    }
}
