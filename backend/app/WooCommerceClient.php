<?php

namespace App;

use App\Models\StoreIntegration;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * GET-only WooCommerce REST client. Root's saved connection wins; the server environment is the fallback.
 */
class WooCommerceClient
{
    /** @return array{url: ?string, key: ?string, secret: ?string, source: string} */
    public function credentials(): array
    {
        $saved = StoreIntegration::find('woocommerce');
        try {
            if ($saved && $saved->store_url && $saved->getRawOriginal('consumer_key') && $saved->getRawOriginal('consumer_secret')) {
                return ['url' => $saved->store_url, 'key' => $saved->consumer_key, 'secret' => $saved->consumer_secret, 'source' => 'database'];
            }
        } catch (DecryptException) {
            throw new RuntimeException('Store connection cannot be decrypted.');
        }
        $config = config('services.woocommerce');

        return ['url' => $config['url'] ?? null, 'key' => $config['key'] ?? null, 'secret' => $config['secret'] ?? null,
            'source' => ! empty($config['url']) && ! empty($config['key']) ? 'environment' : 'none'];
    }

    /** Account and settings revision fingerprint, including effective credentials without exposing them. */
    public function identity(): string
    {
        return hash('sha256', SourceIdentity::instance().json_encode([$this->credentials(), StoreIntegration::find('woocommerce')?->revision]));
    }

    public static function validUrl(mixed $base): bool
    {
        $parts = is_string($base) ? parse_url($base) : false;

        return $parts && ($parts['scheme'] ?? '') === 'https' && ! empty($parts['host'])
            && ! isset($parts['user']) && ! isset($parts['pass']) && ! isset($parts['query']) && ! isset($parts['fragment']);
    }

    public function get(string $path, array $query = [], bool $allowMissing = false, ?array $credentials = null): Response
    {
        ['url' => $base, 'key' => $key, 'secret' => $secret] = $credentials ?? $this->credentials();
        if (! self::validUrl($base) || ! is_string($key) || ! str_starts_with($key, 'ck_')
            || ! is_string($secret) || ! str_starts_with($secret, 'cs_')) {
            throw new RuntimeException('Store connection is not configured.');
        }
        // Never follow a redirect carrying the store's Basic authentication credentials.
        $response = Http::acceptJson()->withBasicAuth($key, $secret)
            ->connectTimeout(3)->timeout(15)->withOptions(['allow_redirects' => false])
            ->get(rtrim($base, '/').'/wp-json/wc/v3/'.ltrim($path, '/'), $query);
        if (! $response->successful() && ! ($allowMissing && $response->status() === 404)) {
            // Do not throw the upstream response: its body/URL can contain private data.
            throw new RuntimeException('Store connection failed.', $response->status());
        }

        return $response;
    }
}
