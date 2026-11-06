<?php

namespace App;

use App\Models\CommerceOrder;
use App\Models\CommerceSyncState;
use App\Models\CommerceWebhookEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

/** Resumable bounded modified-date windows; only canonical authenticated GET responses enter the mirror. */
class WooOrderSync
{
    public const FIELDS = 'id,number,status,currency,total,date_created_gmt,date_modified_gmt,date_paid_gmt,date_completed_gmt,billing,shipping,line_items,payment_method,payment_method_title,shipping_lines,shipping_total,total_tax,discount_total,created_via,meta_data';

    public function __construct(private OrderMirror $mirror, private WooCommerceClient $client) {}

    public function run(int $pages = 5, int $events = 10): array
    {
        if (! $this->mirror->enabled()) {
            return ['status' => 'disabled'];
        }
        OrderMirror::assertDatabase();
        $scope = $this->mirror->scope();
        $lock = Cache::lock('woo-order-sync.'.$scope, 180);
        if (! $lock->get()) {
            return ['status' => 'busy'];
        }
        $deadline = microtime(true) + 80;
        $state = $this->mirror->state();
        try {
            $state->forceFill(['last_attempt_at' => now()])->save();
            $this->events($scope, $events, $deadline);
            $state->refresh();
            if ($pages > 0) {
                $this->poll($state, min(50, max(1, $pages)), $deadline);
                $this->reconcile($state, $deadline);
            }

            return ['status' => $state->last_error ? 'retrying' : 'ok', ...$this->mirror->metadata()];
        } catch (Throwable) {
            // Discard a rejected cursor assignment before persisting the retry marker.
            $state->refresh();
            $state->forceFill(['last_error' => 'upstream_unavailable', 'revision' => $state->revision + 1])->save();

            return ['status' => 'failed', 'error' => 'upstream_unavailable'];
        } finally {
            $lock->release();
        }
    }

    private function poll(CommerceSyncState $state, int $pages, float $deadline): void
    {
        if (! $state->window_end) {
            $state->forceFill(['window_start' => $state->watermark?->subMinutes(2) ?? CarbonImmutable::parse('1970-01-02T00:00:00', 'UTC'),
                'window_end' => CarbonImmutable::now('UTC')->subSeconds(5), 'next_page' => 1, 'digest' => '', 'previous_digest' => null])->save();
        }
        for ($batch = 0; $batch < $pages && microtime(true) < $deadline - 16; $batch++) {
            if ($state->scope !== $this->mirror->scope()) {
                throw new RuntimeException('Order source changed.');
            }
            $response = $this->client->get('orders', ['per_page' => 100, 'page' => $state->next_page, 'orderby' => 'modified', 'order' => 'asc',
                'modified_after' => $state->window_start->format('Y-m-d\TH:i:s'), 'modified_before' => $state->window_end->format('Y-m-d\TH:i:s'),
                'dates_are_gmt' => true, 'status' => 'any', '_fields' => self::FIELDS]);
            $rows = $response->json();
            $totalPages = filter_var($response->header('X-WP-TotalPages'), FILTER_VALIDATE_INT);
            if (! is_array($rows) || ! array_is_list($rows) || $totalPages === false || $totalPages < 0) {
                throw new RuntimeException('Invalid order sync response.');
            }
            $digest = $state->digest;
            foreach ($rows as $raw) {
                $this->mirror->store($raw, $state->scope);
                $digest = hash('sha256', $digest.'|'.$raw['id'].'|'.$raw['date_modified_gmt']);
            }
            $state->forceFill(['digest' => $digest, 'next_page' => $state->next_page + 1, 'revision' => $state->revision + 1])->save();
            if ($state->next_page <= max(1, $totalPages)) {
                continue;
            }
            // Offset pagination is not a snapshot. Require two matching complete passes before advancing the watermark.
            if ($state->previous_digest !== $digest) {
                $state->forceFill(['previous_digest' => $digest, 'digest' => '', 'next_page' => 1])->save();

                continue;
            }
            $state->forceFill(['watermark' => $state->window_end, 'window_start' => null, 'window_end' => null,
                'next_page' => 1, 'digest' => '', 'previous_digest' => null, 'backfill_complete' => true,
                'last_success_at' => now(), 'last_error' => null, 'revision' => $state->revision + 1])->save();
            break;
        }
    }

    private function events(string $scope, int $limit, float $deadline): void
    {
        $events = CommerceWebhookEvent::where('scope', $scope)->whereNull('processed_at')->where('available_at', '<=', now())->orderBy('id')->limit(max(0, $limit))->get();
        foreach ($events as $event) {
            if (microtime(true) >= $deadline - 16) {
                break;
            }
            try {
                $this->refresh((int) $event->external_id, $scope);
                $event->forceFill(['processed_at' => now(), 'attempts' => $event->attempts + 1])->save();
                CommerceSyncState::whereKey($scope)->increment('revision');
            } catch (Throwable) {
                $event->forceFill(['attempts' => $event->attempts + 1, 'available_at' => now()->addSeconds(min(3600, 120 * (2 ** min(5, $event->attempts))))])->save();
            }
        }
    }

    public function refresh(int $id, string $scope): void
    {
        if ($scope !== $this->mirror->scope()) {
            throw new RuntimeException('Order source changed.');
        }
        $response = $this->client->get('orders/'.$id, ['_fields' => self::FIELDS], true);
        if ($response->status() === 404) {
            if ($response->json('code') !== 'woocommerce_rest_shop_order_invalid_id') {
                throw new RuntimeException('Canonical missing-order proof is unavailable.');
            }
            $this->mirror->missing($id, $scope);

            return;
        }
        $raw = $response->json();
        if (! is_array($raw) || ($raw['id'] ?? null) !== $id) {
            throw new RuntimeException('Invalid canonical order.');
        }
        $this->mirror->store($raw, $scope);
    }

    /** Round-robin canonical checks recover missed deletions; absence from a page is never proof of deletion. */
    private function reconcile(CommerceSyncState $state, float $deadline): void
    {
        if (! $state->backfill_complete) {
            return;
        }
        $records = CommerceOrder::where('scope', $state->scope)->where('id', '>', $state->reconcile_after)->orderBy('id')->limit(5)->get(['id', 'external_id']);
        foreach ($records as $record) {
            if (microtime(true) >= $deadline - 16) {
                break;
            }
            $this->refresh((int) $record->external_id, $state->scope);
            $state->forceFill(['reconcile_after' => $record->id, 'revision' => $state->revision + 1])->save();
        }
        if ($records->isEmpty()) {
            $state->forceFill(['reconcile_after' => 0])->save();
        }
    }
}
