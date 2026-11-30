<?php

namespace App;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

/** Read-only KeyCRM app API adapter. The only POST is authentication; message and automation writes are absent. */
class KeyCrmSmsHistory
{
    public function configured(): bool
    {
        return CrmDeployment::isMaruderm()
            && (string) config('services.keycrm_sms.username') !== '' && (string) config('services.keycrm_sms.password') !== '';
    }

    public function identity(): string
    {
        return hash('sha256', json_encode([SourceIdentity::instance(), config('services.keycrm_sms.username'), config('services.keycrm_sms.password')]));
    }

    /** Complete order identity index, including closed/cancelled and disabled statuses. No contact details are cached. */
    public function orders(): array
    {
        return $this->remember('orders', function (): array {
            $statuses = $this->get('/orders/statuses', ['with_disabled' => 1]);
            $ids = array_column($statuses['data'] ?? $statuses, 'id');
            if (! $ids) {
                throw new RuntimeException('SMS order index unavailable.');
            }
            $result = [];
            for ($page = 1; $page <= 10; $page++) {
                $data = $this->get('/orders', ['filters' => ['status_id' => implode(',', $ids)], 'page' => $page, 'per_page' => 50, 'orderBy' => 'ordered_at|desc']);
                if (! is_array($data['data'] ?? null) || ! array_is_list($data['data'])) {
                    throw new RuntimeException('SMS order index invalid.');
                }
                foreach ($data['data'] as $row) {
                    $result[] = ['id' => (int) $row['id'], 'source_id' => (int) $row['source_id'],
                        'source_uuid' => (string) ($row['source_uuid'] ?? ''), 'client_id' => (int) ($row['client_id'] ?? 0)];
                }
                $last = $data['meta']['last_page'] ?? $data['last_page'] ?? null;
                if (! is_numeric($last)) {
                    throw new RuntimeException('SMS pagination unavailable.');
                }
                if ($page >= (int) $last) {
                    return $result;
                }
            }
            throw new RuntimeException('SMS order index incomplete.');
        });
    }

    public function messages(int $client): array
    {
        return $this->remember('messages.'.$client, function () use ($client): array {
            $rows = $this->get('/conversations/messages/by_client/'.$client);
            if (! array_is_list($rows)) {
                throw new RuntimeException('SMS message history invalid.');
            }

            return array_values(array_map(fn (array $row): array => ['id' => $row['id'], 'external_id' => $row['external_id'] ?? '',
                'created_at' => $row['created_at'] ?? null], array_filter($rows,
                    fn (array $row): bool => ($row['channel_driver'] ?? '') === 'turbo_sms' && ($row['type'] ?? '') === 'outgoing')));
        });
    }

    /** Send-action timestamps only; an action alone never proves sending or delivery. */
    public function events(int $order): array
    {
        return $this->remember('events.'.$order, function () use ($order): array {
            $events = [];
            for ($page = 1; $page <= 6; $page++) {
                $data = $this->get('/auditing/order/'.$order, ['page' => $page]);
                if (! is_array($data['data'] ?? null) || ! is_numeric($data['last_page'] ?? null)) {
                    throw new RuntimeException('SMS audit history invalid.');
                }
                foreach ($data['data'] as $row) {
                    if (($row['action'] ?? '') === 'system_action' && ($row['context']['message'] ?? '') === 'send_message') {
                        $events[] = (string) ($row['created_at'] ?? '');
                    }
                }
                if ($page >= (int) $data['last_page']) {
                    return $events;
                }
            }
            throw new RuntimeException('SMS audit history incomplete.');
        });
    }

    private function remember(string $key, callable $read): array
    {
        if (! $this->configured()) {
            throw new RuntimeException('SMS history is not configured for this CRM installation.');
        }

        return Cache::remember('keycrm.sms.'.$this->identity().'.'.$key, 120, $read);
    }

    private function client(): PendingRequest
    {
        return Http::acceptJson()->asJson()->connectTimeout(3)->timeout(8)
            ->withHeaders(['Origin' => config('crm-deployment.maruderm.keycrm_sms.origin'), 'UserLocale' => 'en'])
            ->withUserAgent(config('crm-deployment.maruderm.keycrm_sms.user_agent'))->withOptions(['allow_redirects' => false, 'verify' => true]);
    }

    private function permit(): void
    {
        $key = 'keycrm.sms.rate.'.$this->identity();
        if (RateLimiter::tooManyAttempts($key, 55)) {
            throw new RuntimeException('SMS history rate limited.');
        }
        RateLimiter::hit($key, 60);
    }

    private function token(): string
    {
        $encrypted = Cache::remember('keycrm.sms.auth.'.$this->identity(), 600, function (): string {
            $this->permit();
            $response = $this->client()->post(config('crm-deployment.maruderm.keycrm_sms.api').'/auth/login', ['username' => config('services.keycrm_sms.username'), 'password' => config('services.keycrm_sms.password')]);
            $token = $response->json('access_token');
            if (! $response->successful() || ! is_string($token) || $token === '') {
                throw new RuntimeException('SMS history sign-in unavailable.');
            }

            return Crypt::encryptString($token);
        });

        return Crypt::decryptString($encrypted);
    }

    private function get(string $path, array $query = []): array
    {
        $token = $this->token();
        $this->permit();
        $response = $this->client()->withToken($token)->get(config('crm-deployment.maruderm.keycrm_sms.api').$path, $query);
        if ($response->status() === 401) {
            Cache::forget('keycrm.sms.auth.'.$this->identity());
        }
        if (! $response->successful() || ! is_array($response->json())) {
            throw new RuntimeException('SMS history unavailable.');
        }

        return $response->json();
    }
}
