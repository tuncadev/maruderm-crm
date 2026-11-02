<?php

namespace App;

use Illuminate\Http\Client\Response;

/** TurboSMS HTTP API. Connection checks only read balance; no message endpoints are exposed. */
class TurboSmsSettings extends ServiceIntegrationSettings
{
    public function provider(): string
    {
        return 'turbosms';
    }

    public function category(): string
    {
        return 'communications';
    }

    public function fields(): array
    {
        return ['token' => ['type' => 'secret', 'required' => true],
            'sender' => ['type' => 'text', 'required' => false]];
    }

    public function endpoint(array $credentials): string
    {
        return 'https://api.turbosms.ua';
    }

    public function documentation(): string
    {
        return 'https://turbosms.ua/en/api.html';
    }

    public function test(array $credentials): array
    {
        $balance = $this->probe(fn () => $this->client()->withToken((string) $credentials['token'])
            ->get($this->endpoint($credentials).'/user/balance.json'),
            function (Response $response): string {
                // TurboSMS returns HTTP 200 for API errors too; never rely on HTTP status alone.
                if (in_array($response->json('response_code'), [103, 105, 106], true)) {
                    return 'rejected';
                }

                return $response->successful() && $response->json('response_code') === 0
                    && is_numeric($response->json('response_result.balance')) ? 'available' : 'unavailable';
            });

        return $this->summarize(['balance' => $balance]);
    }
}
