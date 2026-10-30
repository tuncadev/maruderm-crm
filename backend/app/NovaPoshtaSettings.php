<?php

namespace App;

use App\Models\ShippingIntegration;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Root-managed Nova Poshta connection: DTO, connection test and sender/city/branch lookups.
 * Only reads are called (getCounterparties, getCounterpartyContactPersons, getCities, getWarehouses,
 * getStatusDocuments); the CRM never creates, edits or deletes waybills, counterparties or contacts.
 */
class NovaPoshtaSettings
{
    public const ENDPOINT = 'https://api.novaposhta.ua/v2.0/json/';

    public const PAYERS = ['Sender', 'Recipient'];

    public const CARGO_TYPES = ['Parcel', 'Cargo', 'Documents'];

    public const PAYMENT_METHODS = ['Cash', 'NonCash'];

    public const REF = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public static function record(): ShippingIntegration
    {
        return ShippingIntegration::firstOrNew(['provider' => 'nova_poshta'], ['revision' => 0, 'status' => 'not_tested']);
    }

    /** Defaults mirror the storefront's WordPress shipping plugin: recipient pays, parcel, cash. */
    public static function defaults(): array
    {
        return [
            'sender' => ['counterparty_ref' => '', 'counterparty_name' => '', 'contact_ref' => '', 'contact_name' => '',
                'phone' => '', 'city_ref' => '', 'city_name' => '', 'warehouse_ref' => '', 'warehouse_name' => '', 'warehouse_number' => ''],
            'shipment' => ['payer' => 'Recipient', 'cod_payer' => 'Recipient', 'cargo_type' => 'Parcel', 'payment_method' => 'Cash',
                'weight' => 0.5, 'length' => 0, 'width' => 0, 'height' => 0, 'description' => ''],
        ];
    }

    public function dto(ShippingIntegration $item): array
    {
        try {
            $key = $item->api_key;
            $settings = $item->settings ?? [];
        } catch (DecryptException) {
            $key = null;
            $settings = [];
        }

        return ['hasKey' => $item->getRawOriginal('api_key') !== null,
            'keyPreview' => $key ? substr($key, 0, 4).'••••••••'.substr($key, -4) : null,
            'settings' => array_replace_recursive(self::defaults(), array_intersect_key($settings, self::defaults())),
            'status' => $item->status ?? 'not_tested', 'checks' => $item->checks ?? [],
            'checkedAt' => $item->checked_at?->toIso8601String(), 'revision' => (int) $item->revision];
    }

    /** Checks the key, then that the saved sender, contact and branch still exist in the account. */
    public function test(ShippingIntegration $item): array
    {
        $sender = ($item->settings ?? [])['sender'] ?? [];
        $checks = [];
        try {
            $counterparties = $this->call($item, 'Counterparty', 'getCounterparties', ['CounterpartyProperty' => 'Sender', 'Page' => '1']);
            $checks['api_key'] = 'available';
        } catch (NovaPoshtaRejected) {
            return ['status' => 'rejected', 'checks' => ['api_key' => 'rejected']];
        } catch (Throwable) {
            return ['status' => 'unavailable', 'checks' => ['api_key' => 'unavailable']];
        }
        $checks['sender'] = $this->contains($counterparties, $sender['counterparty_ref'] ?? '');
        $checks['contact'] = $checks['sender'] === 'available'
            ? $this->probe(fn () => $this->call($item, 'Counterparty', 'getCounterpartyContactPersons', ['Ref' => $sender['counterparty_ref'], 'Page' => '1']), $sender['contact_ref'] ?? '')
            : 'not_set';
        $checks['warehouse'] = ($sender['city_ref'] ?? '') !== ''
            ? $this->probe(fn () => $this->call($item, 'Address', 'getWarehouses', ['CityRef' => $sender['city_ref'], 'FindByString' => (string) ($sender['warehouse_number'] ?? ''), 'Limit' => '50']), $sender['warehouse_ref'] ?? '')
            : 'not_set';
        $status = count(array_filter($checks, fn (string $state): bool => $state === 'available')) === count($checks) ? 'connected' : 'partial';

        return ['status' => $status, 'checks' => $checks];
    }

    /** Sender counterparties with their contact persons, for picking refs instead of typing them. */
    public function senders(ShippingIntegration $item): array
    {
        return array_map(fn (array $counterparty): array => [
            'ref' => (string) $counterparty['Ref'], 'name' => (string) ($counterparty['Description'] ?? ''),
            'contacts' => array_map(fn (array $contact): array => [
                'ref' => (string) $contact['Ref'], 'name' => (string) ($contact['Description'] ?? ''), 'phone' => (string) ($contact['Phones'] ?? ''),
            ], $this->rows($this->call($item, 'Counterparty', 'getCounterpartyContactPersons', ['Ref' => $counterparty['Ref'], 'Page' => '1']))),
        ], array_slice($this->rows($this->call($item, 'Counterparty', 'getCounterparties', ['CounterpartyProperty' => 'Sender', 'Page' => '1'])), 0, 10));
    }

    public function cities(ShippingIntegration $item, string $search): array
    {
        return array_map(fn (array $city): array => [
            'ref' => (string) $city['Ref'], 'name' => (string) ($city['Description'] ?? ''), 'area' => (string) ($city['AreaDescription'] ?? ''),
        ], $this->rows($this->call($item, 'Address', 'getCities', ['FindByString' => $search, 'Limit' => '20', 'Page' => '1'])));
    }

    public function warehouses(ShippingIntegration $item, string $cityRef, string $search): array
    {
        return array_map(fn (array $warehouse): array => [
            'ref' => (string) $warehouse['Ref'], 'name' => (string) ($warehouse['Description'] ?? ''), 'number' => (string) ($warehouse['Number'] ?? ''),
        ], $this->rows($this->call($item, 'Address', 'getWarehouses', ['CityRef' => $cityRef, 'FindByString' => $search, 'Limit' => '30', 'Page' => '1'])));
    }

    /** Tracking record for one waybill, or null when no key is saved. The phone unlocks recipient-side dates. */
    public function track(string $number, string $phone = ''): ?array
    {
        $item = ShippingIntegration::find('nova_poshta');
        if (! $item?->getRawOriginal('api_key')) {
            return null;
        }
        $data = $this->call($item, 'TrackingDocument', 'getStatusDocuments', ['Documents' => [['DocumentNumber' => $number, 'Phone' => preg_replace('/\D/', '', $phone)]]]);

        return is_array($data[0] ?? null) ? $data[0] : null;
    }

    private function contains(array $rows, string $ref): string
    {
        if ($ref === '') {
            return 'not_set';
        }

        return in_array(strtolower($ref), array_map(fn (array $row): string => strtolower((string) ($row['Ref'] ?? '')), $rows), true) ? 'available' : 'missing';
    }

    private function probe(callable $read, string $ref): string
    {
        if ($ref === '') {
            return 'not_set';
        }
        try {
            return $this->contains($read(), $ref);
        } catch (Throwable) {
            return 'unavailable';
        }
    }

    /** Keep only rows that carry a well-formed Ref; anything else from the carrier is ignored. */
    private function rows(array $data): array
    {
        return array_values(array_filter($data, fn ($row): bool => is_array($row) && is_string($row['Ref'] ?? null) && preg_match(self::REF, $row['Ref'])));
    }

    /** Nova Poshta's API is JSON-RPC over POST; only the read methods above are ever called. */
    private function call(ShippingIntegration $item, string $model, string $method, array $properties): array
    {
        $key = $item->api_key;
        if (! is_string($key) || $key === '') {
            throw new RuntimeException('Missing credential.');
        }
        $response = Http::acceptJson()->asJson()->connectTimeout(5)->timeout(12)
            ->withOptions(['allow_redirects' => false, 'verify' => true])
            ->post(self::ENDPOINT, ['apiKey' => $key, 'modelName' => $model, 'calledMethod' => $method, 'methodProperties' => $properties]);
        if (! $response->successful() || ! is_bool($response->json('success'))) {
            throw new RuntimeException('Nova Poshta unavailable.');
        }
        if (! $response->json('success')) {
            $errors = implode(' ', array_filter((array) $response->json('errors'), 'is_string'));
            throw preg_match('/api ?key/i', $errors) ? new NovaPoshtaRejected : new RuntimeException('Nova Poshta request failed.');
        }
        $data = $response->json('data');

        return is_array($data) && array_is_list($data) ? $data : throw new RuntimeException('Invalid Nova Poshta response.');
    }
}
