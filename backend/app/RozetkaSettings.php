<?php

namespace App;

use App\Models\MarketplaceAccount;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Root-managed Rozetka Seller API account, mirroring the storefront's WordPress client: username and
 * password log in through POST /sites (password base64-encoded) for a bearer token. The CRM is read-only:
 * the connection test logs in and reads one page of orders; nothing is ever written to Rozetka.
 */
class RozetkaSettings
{
    public const ENDPOINT = 'https://api-seller.rozetka.com.ua';

    public const DOCUMENTATION = 'https://api-seller.rozetka.com.ua/apidoc/';

    public const LANGUAGES = ['uk', 'ru'];

    public static function record(): MarketplaceAccount
    {
        return MarketplaceAccount::firstOrNew(['provider' => 'rozetka'], ['revision' => 0, 'status' => 'not_tested']);
    }

    public static function defaults(): array
    {
        return ['content_language' => 'uk'];
    }

    public function dto(MarketplaceAccount $item): array
    {
        try {
            $username = $item->username;
        } catch (DecryptException) {
            $username = null;
        }

        return ['username' => $username ?? '', 'hasPassword' => $item->getRawOriginal('password') !== null,
            'settings' => [...self::defaults(), ...array_intersect_key($item->settings ?? [], self::defaults())],
            'apiUrl' => self::ENDPOINT, 'documentationUrl' => self::DOCUMENTATION,
            'status' => $item->status ?? 'not_tested', 'checks' => $item->checks ?? [],
            'checkedAt' => $item->checked_at?->toIso8601String(), 'revision' => (int) $item->revision];
    }

    /** Logs in, then reads the first page of orders with the issued token. */
    public function test(MarketplaceAccount $item): array
    {
        try {
            $token = $this->login($item);
        } catch (RozetkaRejected) {
            return ['status' => 'rejected', 'checks' => ['login' => 'rejected']];
        } catch (Throwable) {
            return ['status' => 'unavailable', 'checks' => ['login' => 'unavailable']];
        }
        try {
            $this->read($item, $token, '/orders/search', ['page' => 1]);
            $orders = 'available';
        } catch (Throwable) {
            $orders = 'unavailable';
        }

        return ['status' => $orders === 'available' ? 'connected' : 'partial', 'checks' => ['login' => 'available', 'orders' => $orders]];
    }

    /** The saved account, or null when no username and password are stored. */
    public static function configured(): ?MarketplaceAccount
    {
        $item = MarketplaceAccount::find('rozetka');

        return $item?->getRawOriginal('username') && $item->getRawOriginal('password') ? $item : null;
    }

    /**
     * Authorized GET for read-only callers (orders). The bearer token is cached encrypted for the
     * account revision; an expired session (Rozetka may answer it with HTTP 200) gets one fresh login.
     */
    public function get(MarketplaceAccount $item, string $path, array $query = []): array
    {
        $key = 'rozetka.token.'.SourceIdentity::integration($item);
        $cached = Cache::get($key);
        if (is_string($cached)) {
            try {
                return $this->read($item, Crypt::decryptString($cached), $path, $query);
            } catch (Throwable) {
                Cache::forget($key);
            }
        }
        $token = $this->login($item);
        Cache::put($key, Crypt::encryptString($token), now()->addHours(12));

        return $this->read($item, $token, $path, $query);
    }

    private function login(MarketplaceAccount $item): string
    {
        $username = $item->username;
        $password = $item->password;
        if (! is_string($username) || $username === '' || ! is_string($password) || $password === '') {
            throw new RuntimeException('Missing credential.');
        }
        $response = $this->client($item)->post(self::ENDPOINT.'/sites', ['username' => $username, 'password' => base64_encode($password)]);
        if (! $response->successful()) {
            throw new RuntimeException('Rozetka unavailable.');
        }
        $token = $response->json('content.access_token');
        if ($response->json('success') !== true || ! is_string($token) || $token === '') {
            throw new RozetkaRejected;
        }

        return $token;
    }

    private function read(MarketplaceAccount $item, string $token, string $path, array $query): array
    {
        $response = $this->client($item)->withToken($token)->get(self::ENDPOINT.$path, $query);
        if (! $response->successful() || $response->json('success') !== true || ! is_array($response->json('content'))) {
            throw new RuntimeException('Rozetka request failed.');
        }

        return $response->json('content');
    }

    private function client(MarketplaceAccount $item)
    {
        $language = ($item->settings ?? [])['content_language'] ?? 'uk';

        return Http::acceptJson()->asJson()->connectTimeout(5)->timeout(15)
            ->withHeaders(['Content-Language' => in_array($language, self::LANGUAGES, true) ? $language : 'uk'])
            ->withOptions(['allow_redirects' => false, 'verify' => true]);
    }
}
