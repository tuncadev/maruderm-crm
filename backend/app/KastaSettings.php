<?php

namespace App;

use App\Models\MarketplaceAccount;
use RuntimeException;
use Throwable;

/**
 * Kasta Hub supplier API (https://hub.kasta.ua/api-docs). The API key is sent in the Authorization header.
 * The connection test reads one page of the product list; nothing is ever written to Kasta.
 */
class KastaSettings extends KeyMarketplace
{
    public function provider(): string
    {
        return 'kasta';
    }

    public function usesUsername(): bool
    {
        return false;
    }

    public function endpoint(): string
    {
        return rtrim((string) config('services.kasta.url', 'https://hub.kasta.ua'), '/');
    }

    public function documentation(): string
    {
        return 'https://hub.kasta.ua/api-docs/index.html';
    }

    public function test(MarketplaceAccount $item): array
    {
        try {
            $response = $this->request($item)->get($this->endpoint().'/api/products/list', ['limit' => 1]);
        } catch (Throwable) {
            return ['status' => 'unavailable', 'checks' => ['login' => 'unavailable']];
        }
        if (in_array($response->status(), [401, 403], true)) {
            return ['status' => 'rejected', 'checks' => ['login' => 'rejected']];
        }
        $products = $response->successful() && is_array($response->json()) ? 'available' : 'unavailable';

        return ['status' => $products === 'available' ? 'connected' : 'partial', 'checks' => ['login' => 'available', 'products' => $products]];
    }

    /** Authorized GET for read-only callers. */
    public function get(MarketplaceAccount $item, string $path, array $query = []): array
    {
        $response = $this->request($item)->get($this->endpoint().$path, $query);
        if (! $response->successful() || ! is_array($response->json())) {
            throw new RuntimeException('Kasta request failed.');
        }

        return $response->json();
    }

    private function request(MarketplaceAccount $item)
    {
        $key = $item->password;
        if (! is_string($key) || $key === '') {
            throw new RuntimeException('Missing credential.');
        }

        return $this->client()->withHeaders(['Authorization' => $key]);
    }
}
