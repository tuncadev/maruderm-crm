<?php

namespace App;

use App\Models\MarketplaceAccount;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;
use Throwable;

/**
 * EVA Merchant API, as used by the storefront's EVA order sync: the seller-cabinet login posts to /token
 * for a JWT access token (one day). Responses are wrapped in {success, message, data, pagination}.
 * Cloudflare rejects requests without an identifiable User-Agent. The CRM only reads orders.
 */
class EvaSettings extends KeyMarketplace
{
    public function provider(): string
    {
        return 'eva';
    }

    public function usesUsername(): bool
    {
        return true;
    }

    public function endpoint(): string
    {
        return rtrim((string) config('services.eva.url', 'https://merchant-api.eva.ua/api/v1'), '/');
    }

    public function documentation(): string
    {
        return 'https://merchant-api.eva.ua/api/docs';
    }

    /** Signs in, then reads one order. */
    public function test(MarketplaceAccount $item): array
    {
        try {
            $token = $this->login($item);
        } catch (MarketplaceRejected) {
            return ['status' => 'rejected', 'checks' => ['login' => 'rejected']];
        } catch (Throwable) {
            return ['status' => 'unavailable', 'checks' => ['login' => 'unavailable']];
        }
        try {
            $this->read($token, '/orders', ['limit' => 1, 'offset' => 0]);
            $orders = 'available';
        } catch (Throwable) {
            $orders = 'unavailable';
        }

        return ['status' => $orders === 'available' ? 'connected' : 'partial', 'checks' => ['login' => 'available', 'orders' => $orders]];
    }

    /** Authorized GET for read-only callers; the access token is cached encrypted for the account revision. */
    public function get(MarketplaceAccount $item, string $path, array $query = []): array
    {
        $key = 'eva.token.'.SourceIdentity::integration($item);
        $cached = Cache::get($key);
        if (is_string($cached)) {
            try {
                return $this->read(Crypt::decryptString($cached), $path, $query);
            } catch (Throwable) {
                Cache::forget($key);
            }
        }
        $token = $this->login($item);
        Cache::put($key, Crypt::encryptString($token), now()->addHours(12));

        return $this->read($token, $path, $query);
    }

    private function login(MarketplaceAccount $item): string
    {
        $username = $item->username;
        $password = $item->password;
        if (! is_string($username) || $username === '' || ! is_string($password) || $password === '') {
            throw new RuntimeException('Missing credential.');
        }
        $response = $this->client()->post($this->endpoint().'/token', ['username' => $username, 'password' => $password]);
        if (in_array($response->status(), [400, 401, 403], true)) {
            throw new MarketplaceRejected;
        }
        $token = $response->json('data.access');
        if (! $response->successful()) {
            throw new RuntimeException('EVA unavailable.');
        }
        if (! is_string($token) || $token === '') {
            throw new MarketplaceRejected;
        }

        return $token;
    }

    private function read(string $token, string $path, array $query): array
    {
        $response = $this->client()->withToken($token)->get($this->endpoint().$path, $query);
        if (! $response->successful() || ! is_array($response->json())) {
            throw new RuntimeException('EVA request failed.');
        }

        return $response->json();
    }
}
