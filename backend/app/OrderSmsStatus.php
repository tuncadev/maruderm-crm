<?php

namespace App;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/** Order identity + unique send-event correlation, verified against TurboSMS. Customer identity alone is insufficient. */
class OrderSmsStatus
{
    public function __construct(private KeyCrmSmsHistory $history, private TurboSmsSettings $settings) {}

    public function inspect(array $references): array
    {
        $result = array_map(fn (array $ref): array => [...$ref, 'sms' => self::status('unknown')], $references);
        if (! $this->history->configured()) {
            return array_map(fn (array $ref): array => [...$ref, 'sms' => self::status('not_connected')], $references);
        }
        $settings = $this->settings->record();
        if (! $this->settings->configured($settings)) {
            return array_map(fn (array $ref): array => [...$ref, 'sms' => self::status('not_connected')], $references);
        }
        try {
            $orders = $this->history->orders();
        } catch (Throwable) {
            return $result;
        }
        $sourceIds = config('crm-deployment.maruderm.keycrm_sms.source_ids');
        foreach ($references as $index => $ref) {
            $matches = array_values(array_filter($orders, fn (array $order): bool => $order['source_id'] === ($sourceIds[$ref['source']] ?? null)
                && $order['source_uuid'] === (string) $ref['id']));
            if (count($matches) !== 1 || ! $matches[0]['client_id']) {
                continue;
            }
            $order = $matches[0];
            try {
                $siblings = array_values(array_filter($orders, fn (array $other): bool => $other['client_id'] === $order['client_id']));
                // Avoid an unbounded history crawl for frequent buyers. Uncertainty must not become a positive match.
                if (count($siblings) > 5) {
                    continue;
                }
                $events = [];
                foreach ($siblings as $sibling) {
                    $events[$sibling['id']] = $this->history->events($sibling['id']);
                }
                $messages = $this->history->messages($order['client_id']);
                $matched = self::correlate($order['id'], $messages, $events);
                if ($matched === null) {
                    continue;
                }
                if ($matched === []) {
                    $result[$index]['sms'] = self::status(empty($events[$order['id']]) ? 'no_record' : 'unknown');

                    continue;
                }
                $ids = array_column($matched, 'external_id');
                if (array_any($ids, fn ($id): bool => ! is_string($id) || ! preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i', $id))) {
                    continue;
                }
                $states = $this->delivery($ids, $this->settings->credentials($settings));
                $counts = [];
                foreach ($ids as $id) {
                    $state = $states[$id] ?? 'unknown';
                    $counts[$state] = ($counts[$state] ?? 0) + 1;
                }
                $state = collect(['failed', 'unknown', 'queued', 'sent', 'delivered'])->first(fn (string $state): bool => isset($counts[$state]));
                $result[$index]['sms'] = ['state' => $state, 'count' => count($matched), 'counts' => $counts];
            } catch (Throwable) {
                // Failed/incomplete lookups never claim that no message was sent and never break the Orders table.
            }
        }

        return $result;
    }

    /** Each message must match exactly one send action across all the customer's orders, within 10 seconds. */
    public static function correlate(int $order, array $messages, array $events): ?array
    {
        $matched = [];
        foreach ($messages as $message) {
            try {
                if (! is_string($message['created_at'] ?? null) || $message['created_at'] === '') {
                    return null;
                }
                $at = CarbonImmutable::parse($message['created_at']);
                $candidates = [];
                foreach ($events as $id => $times) {
                    foreach ($times as $time) {
                        if ($time !== '' && abs($at->diffInMilliseconds(CarbonImmutable::parse($time), false)) <= 10000) {
                            $candidates[] = (int) $id;
                        }
                    }
                }
                if (in_array($order, $candidates, true)) {
                    if (count($candidates) !== 1) {
                        return null;
                    }
                    $matched[] = $message;
                }
            } catch (Throwable) {
                return null;
            }
        }

        return $matched;
    }

    private function delivery(array $ids, array $credentials): array
    {
        sort($ids);
        $key = hash('sha256', SourceIdentity::instance().$credentials['token'].json_encode($ids));

        return Cache::remember('sms.delivery.'.$key, 90, function () use ($ids, $credentials): array {
            $response = Http::acceptJson()->withToken($credentials['token'])->connectTimeout(3)->timeout(8)
                ->withOptions(['allow_redirects' => false, 'verify' => true])
                ->get('https://api.turbosms.ua/message/status.json', ['messages' => $ids]);
            if (! $response->successful() || $response->json('response_code') !== 0 || ! is_array($response->json('response_result'))) {
                throw new RuntimeException('SMS delivery unavailable.');
            }
            $states = [];
            foreach ($response->json('response_result') as $row) {
                if (($row['response_code'] ?? null) !== 0 || ($row['channel'] ?? '') !== 'sms' || ! in_array($row['message_id'] ?? '', $ids, true)) {
                    continue;
                }
                $states[$row['message_id']] = match ($row['status'] ?? '') {
                    'Queued' => 'queued', 'Accepted', 'Sent' => 'sent', 'Delivered' => 'delivered',
                    'Failed', 'Rejected', 'Expired', 'Undelivered', 'Cancelled' => 'failed', default => 'unknown',
                };
            }

            return $states;
        });
    }

    private static function status(string $state): array
    {
        return ['state' => $state, 'count' => 0, 'counts' => []];
    }
}
