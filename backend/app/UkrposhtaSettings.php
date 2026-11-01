<?php

namespace App;

use Illuminate\Http\Client\Response;

/**
 * Ukrposhta eCom, address classifier and status tracking (integrations/api-docs/ukrposhta.md). The eCom bearer goes in
 * the Authorization header, the counterparty token in ?token=, tracking has its own bearer. Mirrors the checks of the
 * morkva-ua-shipping plugin the storefront already uses. Every probe is a GET; nothing is created at Ukrposhta.
 */
class UkrposhtaSettings extends ServiceIntegrationSettings
{
    /** Lookups with ids that cannot exist: an authorized token gets "not found", a bad one 401/403. */
    private const PROBE_ID = 'maruderm-crm-connection-test';

    private const PROBE_BARCODE = '0000000000000';

    public function provider(): string
    {
        return 'ukrposhta';
    }

    public function category(): string
    {
        return 'delivery';
    }

    public function fields(): array
    {
        return ['ecom_bearer' => ['type' => 'secret', 'required' => true], 'counterparty_token' => ['type' => 'secret', 'required' => true],
            'tracking_bearer' => ['type' => 'secret', 'required' => false], 'counterparty_uuid' => ['type' => 'text', 'required' => false],
            'sandbox' => ['type' => 'toggle', 'required' => false]];
    }

    public function endpoint(array $credentials): string
    {
        return ($credentials['sandbox'] ?? false) ? 'https://dev.ukrposhta.ua/ecom/0.0.1' : rtrim((string) config('services.ukrposhta.url', 'https://www.ukrposhta.ua'), '/').'/ecom/0.0.1';
    }

    public function documentation(): string
    {
        return 'https://dev.ukrposhta.ua/documentation';
    }

    public function test(array $credentials): array
    {
        $host = rtrim((string) config('services.ukrposhta.url', 'https://www.ukrposhta.ua'), '/');
        $ecom = $this->client()->withToken((string) $credentials['ecom_bearer']);
        $checks = ['ecom' => $this->probe(fn () => $ecom->get($host.'/address-classifier-ws/get_city_by_region_id_and_district_id_and_city_ua',
            ['region_id' => '', 'district_id' => '', 'city_ua' => 'Київ', 'fuzzy' => 1]),
            fn (Response $response): string => is_array($response->json('fault')) ? 'rejected' : ($response->successful() ? 'available' : 'unavailable'))];
        if ($checks['ecom'] === 'rejected') {
            return ['status' => 'rejected', 'checks' => $checks];
        }
        $checks['counterparty'] = $this->probe(fn () => $ecom->get($this->endpoint($credentials).'/clients/external-id/'.self::PROBE_ID, ['token' => (string) $credentials['counterparty_token']]),
            fn (Response $response): string => $response->successful() || in_array($response->status(), [400, 404], true) ? 'available' : 'unavailable');
        if (($credentials['tracking_bearer'] ?? '') !== '') {
            $checks['tracking'] = $this->probe(fn () => $this->client()->withToken((string) $credentials['tracking_bearer'])
                ->get($host.'/status-tracking/0.0.1/statuses/last', ['barcode' => self::PROBE_BARCODE]),
                fn (Response $response): string => $response->successful() || in_array($response->status(), [400, 404], true) ? 'available' : 'unavailable');
        }

        return $this->summarize($checks);
    }
}
