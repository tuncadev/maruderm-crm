<?php

namespace App;

use App\Models\MarketplaceConnection;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class MarketplaceProm
{
    public const API_DOCS = 'https://public-api.docs.prom.ua/';

    public const IMPORT_DOCS = 'https://support.prom.ua/hc/uk/articles/360004960817';

    public const YML_DOCS = 'https://support.prom.ua/hc/uk/articles/360004963538';

    public static function connection(MarketplaceConnection $item): array
    {
        $preview = null;
        try {
            if ($key = $item->api_key) {
                $preview = strlen($key) > 6 ? substr($key, 0, 3).'••••••••'.substr($key, -3) : '••••••••';
            }
        } catch (DecryptException) {
        }

        return ['id' => $item->id, 'clientLabel' => $item->client_label, 'sellerId' => $item->seller_id,
            'hasKey' => $item->getRawOriginal('api_key') !== null, 'keyPreview' => $preview,
            'status' => $item->status, 'checks' => $item->checks ?? [], 'checkedAt' => $item->checked_at?->toIso8601String(), 'revision' => $item->revision];
    }

    /** Prom remains read-only: only bounded product/order directory probes. */
    public function test(MarketplaceConnection $item): array
    {
        $checks = [];
        foreach (['products', 'orders'] as $scope) {
            try {
                $response = Http::acceptJson()->withToken($item->api_key)->connectTimeout(5)->timeout(12)
                    ->withOptions(['allow_redirects' => false])->get('https://my.prom.ua/api/v1/'.$scope.'/list', ['limit' => 1]);
                $checks[$scope] = match (true) {
                    $response->status() === 401 => 'rejected', $response->status() === 403 => 'forbidden',
                    $response->status() === 429 => 'rate_limited', ! $response->successful() => 'unavailable',
                    ! is_array($response->json($scope)) => 'invalid_response', default => 'available',
                };
            } catch (Throwable) {
                $checks[$scope] = 'unavailable';
            }
            if (in_array($checks[$scope], ['rejected', 'rate_limited'], true)) {
                break;
            }
        }
        $status = count($checks) === 2 && count(array_filter($checks, fn ($s) => $s === 'available')) === 2 ? 'connected'
            : (in_array('available', $checks, true) ? 'partial' : (in_array('rejected', $checks, true) ? 'rejected' : (in_array('forbidden', $checks, true) ? 'permissions_required' : 'unavailable')));

        return ['status' => $status, 'checks' => $checks];
    }

    public static function audit(int $actor, string $action, array $metadata): void
    {
        DB::table('staff_events')->insert(['actor_id' => $actor, 'user_id' => $actor, 'action' => $action,
            'metadata' => json_encode($metadata), 'created_at' => now()]);
    }
}
