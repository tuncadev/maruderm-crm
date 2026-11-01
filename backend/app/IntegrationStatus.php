<?php

namespace App;

use App\Models\MarketplaceConnection;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Read-only health of the order data sources for the sidebar status cards.
 * Reads only the result of each source's last connection test; it never calls a provider.
 */
class IntegrationStatus
{
    /** Stored test outcomes that count as an error, mapped to the reason shown on the card. */
    private const ERRORS = ['partial' => 'partial', 'rejected' => 'rejected', 'unavailable' => 'unavailable',
        'permissions_required' => 'permissions', 'forbidden' => 'permissions', 'rate_limited' => 'rate_limited'];

    public function __construct(private readonly WooCommerceClient $client) {}

    /** @return list<array{key: string, state: 'online'|'error'|'unchecked'|'off', reason: string, checkedAt: ?string}> */
    public function all(): array
    {
        $store = WooCommerceSettings::record();
        $rozetka = RozetkaSettings::record();
        $shipping = NovaPoshtaSettings::record();
        $prom = MarketplaceConnection::query()->whereNotNull('api_key')->get(['status', 'checked_at']);
        try {
            $storeConfigured = $this->client->credentials()['source'] !== 'none';
        } catch (RuntimeException) {
            [$storeConfigured, $store->status] = [true, 'unavailable'];
        }

        return [
            $this->item('woocommerce', $storeConfigured, $store->status, $store->checked_at),
            $this->prom($prom->pluck('status')->all(), $prom->max('checked_at')),
            $this->item('rozetka', $rozetka->getRawOriginal('username') !== null && $rozetka->getRawOriginal('password') !== null, $rozetka->status, $rozetka->checked_at),
            ...array_map(function (string $provider): array {
                $settings = KeyMarketplace::for($provider);
                $item = $settings->record();

                return $this->item($provider, $settings->configured($item), $item->status, $item->checked_at);
            }, array_keys(KeyMarketplace::PROVIDERS)),
            $this->item('nova_poshta', $shipping->getRawOriginal('api_key') !== null, $shipping->status, $shipping->checked_at),
            ...array_map(function (string $provider): array {
                $settings = ServiceIntegrationSettings::for($provider);
                $item = $settings->record();

                return $this->item($provider, $settings->configured($item), $item->status, $item->checked_at);
            }, array_keys(ServiceIntegrationSettings::PROVIDERS)),
        ];
    }

    /** @param list<?string> $statuses one per Prom account; the first failing account decides the reason. */
    private function prom(array $statuses, mixed $checkedAt): array
    {
        $failing = array_values(array_filter($statuses, fn (?string $status): bool => isset(self::ERRORS[$status])));
        $status = $failing[0] ?? (in_array('connected', $statuses, true) && ! in_array('not_tested', $statuses, true) ? 'connected' : 'not_tested');

        return $this->item('prom', $statuses !== [], $status, $checkedAt ? Carbon::parse($checkedAt) : null);
    }

    private function item(string $key, bool $configured, ?string $status, ?Carbon $checkedAt): array
    {
        [$state, $reason] = match (true) {
            ! $configured => ['off', 'not_configured'],
            $status === 'connected' => ['online', 'verified'],
            isset(self::ERRORS[$status]) => ['error', self::ERRORS[$status]],
            default => ['unchecked', 'not_tested'],
        };

        return ['key' => $key, 'state' => $state, 'reason' => $reason, 'checkedAt' => $configured ? $checkedAt?->toIso8601String() : null];
    }
}
