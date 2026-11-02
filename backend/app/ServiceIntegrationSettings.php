<?php

namespace App;

use App\Models\ServiceIntegration;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Root settings for delivery, fiscal and communications providers.
 * Each provider declares its credential fields; values are stored encrypted in service_integrations and secrets are never
 * returned. The CRM only runs read-only connection tests for now. API references live in integrations/api-docs/.
 */
abstract class ServiceIntegrationSettings
{
    public const PROVIDERS = ['meest' => MeestSettings::class, 'ukrposhta' => UkrposhtaSettings::class,
        'checkbox' => CheckboxSettings::class, 'vchasno' => VchasnoSettings::class, 'turbosms' => TurboSmsSettings::class];

    protected const USER_AGENT = 'Maruderm-CRM/1.0 (+https://crm.maruderm.com.ua)';

    abstract public function provider(): string;

    /** 'delivery', 'fiscal' or 'communications' */
    abstract public function category(): string;

    /** @return array<string, array{type: 'text'|'secret'|'toggle', required: bool}> */
    abstract public function fields(): array;

    abstract public function endpoint(array $credentials): string;

    abstract public function documentation(): string;

    /** Read-only checks only: never create shipments, shifts, receipts or messages here. @return array{status: string, checks: array<string, string>} */
    abstract public function test(array $credentials): array;

    public static function for(string $provider): self
    {
        return app(self::PROVIDERS[$provider]);
    }

    public function record(): ServiceIntegration
    {
        return ServiceIntegration::firstOrNew(['provider' => $this->provider()], ['revision' => 0, 'status' => 'not_tested']);
    }

    /** @return array<string, string|bool> */
    public function credentials(ServiceIntegration $item): array
    {
        try {
            $values = $item->getRawOriginal('credentials') !== null ? ($item->credentials ?? []) : [];
        } catch (DecryptException) {
            $values = [];
        }

        return array_intersect_key($values, $this->fields());
    }

    public function configured(ServiceIntegration $item): bool
    {
        $values = $this->credentials($item);
        foreach ($this->fields() as $key => $field) {
            if ($field['required'] && ($values[$key] ?? '') === '') {
                return false;
            }
        }

        return true;
    }

    public function dto(ServiceIntegration $item): array
    {
        $values = $this->credentials($item);
        $fields = [];
        foreach ($this->fields() as $key => $field) {
            $value = $values[$key] ?? ($field['type'] === 'toggle' ? false : '');
            $fields[] = ['key' => $key, 'type' => $field['type'], 'required' => $field['required'],
                'value' => $field['type'] === 'secret' ? '' : $value, 'saved' => $field['type'] === 'secret' ? $value !== '' : null];
        }

        return ['provider' => $this->provider(), 'category' => $this->category(), 'fields' => $fields,
            'configured' => $this->configured($item), 'apiUrl' => $this->endpoint($values), 'documentationUrl' => $this->documentation(),
            'status' => $item->status ?? 'not_tested', 'checks' => $item->checks ?? [],
            'checkedAt' => $item->checked_at?->toIso8601String(), 'revision' => (int) $item->revision];
    }

    protected function client(): PendingRequest
    {
        return Http::acceptJson()->asJson()->connectTimeout(5)->timeout(20)
            ->withUserAgent(self::USER_AGENT)
            ->withOptions(['allow_redirects' => false, 'verify' => true]);
    }

    /** Runs one probe: 401/403 → rejected, transport error or 5xx → unavailable, otherwise the callback decides. */
    protected function probe(callable $request, ?callable $accept = null): string
    {
        try {
            /** @var Response $response */
            $response = $request();
        } catch (Throwable) {
            return 'unavailable';
        }
        if (in_array($response->status(), [401, 403], true)) {
            return 'rejected';
        }
        if ($response->serverError()) {
            return 'unavailable';
        }

        return $accept ? $accept($response) : ($response->successful() ? 'available' : 'unavailable');
    }

    /** @param array<string, string> $checks */
    protected function summarize(array $checks): array
    {
        $states = array_values($checks);
        $status = $states === array_fill(0, count($states), 'available') ? 'connected'
            : (in_array('available', $states, true) ? 'partial' : (in_array('rejected', $states, true) ? 'rejected' : 'unavailable'));

        return ['status' => $status, 'checks' => $checks];
    }
}
