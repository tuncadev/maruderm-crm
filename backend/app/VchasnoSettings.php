<?php

namespace App;

use Illuminate\Http\Client\Response;

/**
 * Вчасно.Каса cloud API (integrations/api-docs/vchasno.md). One endpoint for every task; the cash register token goes
 * in the Authorization header without "Bearer". The test sends task 18 (register status), which does not contact the
 * tax service or create documents. Fiscal tasks (shifts, receipts, reports) are never sent from here.
 */
class VchasnoSettings extends ServiceIntegrationSettings
{
    public function provider(): string
    {
        return 'vchasno';
    }

    public function category(): string
    {
        return 'fiscal';
    }

    public function fields(): array
    {
        return ['token' => ['type' => 'secret', 'required' => true]];
    }

    public function endpoint(array $credentials): string
    {
        return rtrim((string) config('services.vchasno.url', 'https://kasa.vchasno.ua'), '/').'/api/v3/fiscal/execute';
    }

    public function documentation(): string
    {
        return 'https://wiki-kasa.vchasno.ua/uk/cloud/CloudAPI';
    }

    public function test(array $credentials): array
    {
        $register = $this->probe(fn () => $this->client()->timeout(25)->withHeaders(['Authorization' => (string) $credentials['token']])
            ->post($this->endpoint($credentials), ['source' => 'Maruderm CRM', 'tag' => 'crm-status-'.now()->format('YmdHis'), 'fiscal' => ['task' => 18]]),
            fn (Response $response): string => $response->successful() && $response->json('res') === 0 ? 'available'
                : ($response->clientError() ? 'rejected' : 'unavailable'));

        return $this->summarize(['register' => $register]);
    }
}
