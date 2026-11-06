<?php

namespace App;

use App\Models\StoreIntegration;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Key-protected branding only; commerce uses the separately scoped WooCommerce read key. */
class WordPressBridge
{
    public const MIN_KEY_LENGTH = 32;

    /** @return array{url: ?string, key: ?string, source: string} */
    public function credentials(): array
    {
        $saved = StoreIntegration::find('woocommerce');
        try {
            $savedKey = $saved?->getRawOriginal('bridge_key') ? $saved->bridge_key : null;
        } catch (DecryptException) {
            throw new RuntimeException('WordPress bridge key cannot be decrypted.');
        }
        $url = $saved?->store_url ?: config('services.woocommerce.url');
        $key = $savedKey ?: config('services.wordpress.crm_key');

        return ['url' => $url, 'key' => $key,
            'source' => $savedKey ? 'database' : (! empty($key) ? 'environment' : 'none')];
    }

    public function configured(): bool
    {
        ['url' => $url, 'key' => $key] = $this->credentials();

        return WooCommerceClient::validUrl($url) && is_string($key) && strlen($key) >= self::MIN_KEY_LENGTH;
    }

    /** GET a REST route, e.g. `/ecommerce-crm/v1/site` or `/wp/v2/pages`. */
    public function get(string $route, array $query = []): array
    {
        if ($route !== '/ecommerce-crm/v1/site' || $query !== []) {
            throw new RuntimeException('WordPress bridge route is not allowed.');
        }
        ['url' => $url, 'key' => $key] = $this->credentials();
        if (! $this->configured()) {
            throw new RuntimeException('WordPress bridge is not configured.');
        }
        // Never follow a redirect carrying the bridge key.
        $response = Http::acceptJson()->withHeaders(['X-CRM-Key' => $key])
            ->connectTimeout(3)->timeout(10)->withOptions(['allow_redirects' => false])
            ->get(rtrim($url, '/').'/wp-json/'.ltrim($route, '/'), $query);
        if (! $response->successful() || ! is_array($response->json())) {
            // Do not throw the upstream response: its body/URL can contain private data.
            throw new RuntimeException('WordPress bridge request failed.', $response->status());
        }

        return $response->json();
    }
}
