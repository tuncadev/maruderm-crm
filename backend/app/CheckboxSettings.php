<?php

namespace App;

use App\Models\ServiceIntegration;
use Illuminate\Http\Client\Response;
use Throwable;

/**
 * Checkbox PRRO API (integrations/api-docs/checkbox.md). The license key identifies the cash register (X-License-Key);
 * the cashier signs in with a PIN or a login and password for a bearer token. The test reads the register and the cashier profile, then signs out.
 * It never opens shifts or creates receipts.
 */
class CheckboxSettings extends ServiceIntegrationSettings
{
    public function provider(): string
    {
        return 'checkbox';
    }

    public function category(): string
    {
        return 'fiscal';
    }

    public function fields(): array
    {
        return ['license_key' => ['type' => 'secret', 'required' => true], 'pin_code' => ['type' => 'secret', 'required' => false],
            'login' => ['type' => 'text', 'required' => false], 'password' => ['type' => 'secret', 'required' => false]];
    }

    /** The cashier signs in with a PIN (POST /cashier/signinPinCode with the licence key) or with a login and password. */
    public function configured(ServiceIntegration $item): bool
    {
        $values = $this->credentials($item);

        return ($values['license_key'] ?? '') !== ''
            && (($values['pin_code'] ?? '') !== '' || (($values['login'] ?? '') !== '' && ($values['password'] ?? '') !== ''));
    }

    public function endpoint(array $credentials): string
    {
        return rtrim((string) config('services.checkbox.url', 'https://api.checkbox.in.ua/api/v1'), '/');
    }

    public function documentation(): string
    {
        return 'https://api.checkbox.in.ua/api/docs';
    }

    public function test(array $credentials): array
    {
        $base = $this->endpoint($credentials);
        $client = fn () => $this->client()->withHeaders(['X-Client-Name' => 'Maruderm CRM', 'X-Client-Version' => '1.0']);
        $checks = ['license' => $this->probe(fn () => $client()->withHeaders(['X-License-Key' => (string) $credentials['license_key']])->get($base.'/cash-registers/info'),
            fn (Response $response): string => $response->successful() ? 'available' : ($response->clientError() ? 'rejected' : 'unavailable'))];
        $token = null;
        $signIn = ($credentials['pin_code'] ?? '') !== ''
            ? fn () => $client()->withHeaders(['X-License-Key' => (string) $credentials['license_key']])->post($base.'/cashier/signinPinCode', ['pin_code' => (string) $credentials['pin_code']])
            : fn () => $client()->post($base.'/cashier/signin', ['login' => (string) ($credentials['login'] ?? ''), 'password' => (string) ($credentials['password'] ?? '')]);
        $checks['cashier'] = $this->probe($signIn,
            function (Response $response) use (&$token): string {
                $token = $response->json('access_token');

                return $response->successful() && is_string($token) && $token !== '' ? 'available' : ($response->clientError() ? 'rejected' : 'unavailable');
            });
        if ($checks['cashier'] === 'available') {
            $checks['cashier'] = $this->probe(fn () => $client()->withToken($token)->get($base.'/cashier/me'));
            try {
                $client()->withToken($token)->post($base.'/cashier/signout');
            } catch (Throwable) {
                // The token expires on its own; a failed sign-out does not change the result.
            }
        }

        return $this->summarize($checks);
    }
}
