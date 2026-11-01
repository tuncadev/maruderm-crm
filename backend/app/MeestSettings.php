<?php

namespace App;

use Illuminate\Http\Client\Response;

/**
 * Meest Express contract API v3.0 (integrations/api-docs/meest.md). POST /auth trades the contract login and
 * password for a token sent in the `token` header. Answers are {status, info, result}; an Error status may come with
 * HTTP 200. The test signs in and reads the branch-type directory; nothing is created at Meest.
 */
class MeestSettings extends ServiceIntegrationSettings
{
    public function provider(): string
    {
        return 'meest';
    }

    public function category(): string
    {
        return 'delivery';
    }

    public function fields(): array
    {
        return ['username' => ['type' => 'text', 'required' => true], 'password' => ['type' => 'secret', 'required' => true],
            'contract_id' => ['type' => 'text', 'required' => false]];
    }

    public function endpoint(array $credentials): string
    {
        return rtrim((string) config('services.meest.url', 'https://api.meest.com/v3.0/openAPI'), '/');
    }

    public function documentation(): string
    {
        return 'https://documenter.getpostman.com/view/12823986/TVRq1QqQ';
    }

    public function test(array $credentials): array
    {
        $base = $this->endpoint($credentials);
        $token = null;
        $login = $this->probe(fn () => $this->client()->post($base.'/auth', ['username' => (string) $credentials['username'], 'password' => (string) $credentials['password']]),
            function (Response $response) use (&$token): string {
                $token = $response->json('result.token');
                if ($response->successful() && $response->json('status') === 'OK' && is_string($token) && $token !== '') {
                    return 'available';
                }

                return $response->json('status') === 'Error' || $response->clientError() ? 'rejected' : 'unavailable';
            });
        if ($login !== 'available') {
            return ['status' => $login, 'checks' => ['login' => $login]];
        }
        $directory = $this->probe(fn () => $this->client()->withHeaders(['token' => $token])->get($base.'/branchTypes'),
            fn (Response $response): string => $response->successful() && $response->json('status') === 'OK' ? 'available' : 'unavailable');

        return $this->summarize(['login' => 'available', 'directory' => $directory]);
    }
}
