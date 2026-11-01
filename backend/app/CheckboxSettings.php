<?php

namespace App;

use Illuminate\Http\Client\Response;
use Throwable;

/**
 * Checkbox PRRO API (integrations/api-docs/checkbox.md). The license key identifies the cash register (X-License-Key);
 * the cashier signs in for a bearer token. The test reads the register and the cashier profile, then signs out.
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
        return ['license_key' => ['type' => 'secret', 'required' => true], 'login' => ['type' => 'text', 'required' => true],
            'password' => ['type' => 'secret', 'required' => true]];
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
        $checks['cashier'] = $this->probe(fn () => $client()->post($base.'/cashier/signin', ['login' => (string) $credentials['login'], 'password' => (string) $credentials['password']]),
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
