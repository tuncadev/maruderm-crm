<?php

namespace Tests\Feature;

use App\Models\CommerceOrder;
use App\Models\CommerceSyncState;
use App\Models\CommerceWebhookEvent;
use App\OrderMirror;
use App\WooCommerceOrders;
use App\WooOrderSync;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WooOrderSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['order-sync.enabled' => true, 'order-sync.webhook_secret' => str_repeat('s', 40),
            'services.woocommerce.url' => 'https://store.example.test', 'services.woocommerce.key' => 'ck_fixture', 'services.woocommerce.secret' => 'cs_fixture']);
        CarbonImmutable::setTestNow('2026-11-06T12:00:00Z');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function order(int $id = 1, string $modified = '2026-11-06T11:00:00', string $status = 'processing'): array
    {
        return ['id' => $id, 'number' => (string) $id, 'date_created_gmt' => '2026-10-01T10:00:00', 'date_modified_gmt' => $modified,
            'status' => $status, 'currency' => 'UAH', 'total' => '100.00', 'billing' => ['first_name' => 'Fixture', 'email' => 'private@example.test'],
            'line_items' => [['id' => 1, 'name' => 'Product', 'sku' => 'SKU', 'quantity' => 1, 'total' => '100.00']]];
    }

    private function collection(array $orders): void
    {
        Http::fake(['*/orders?*' => Http::response($orders, 200, ['X-WP-TotalPages' => 1]),
            '*/orders/*' => Http::response($orders[0] ?? [], 200)]);
    }

    private function webhook(array $payload, string $topic = 'order.updated', ?string $signature = null)
    {
        $body = json_encode($payload);

        return $this->call('POST', '/api/v1/webhooks/woocommerce/orders', [], [], [], ['CONTENT_TYPE' => 'application/json',
            'HTTP_X_WC_WEBHOOK_TOPIC' => $topic, 'HTTP_X_WC_WEBHOOK_SOURCE' => 'https://store.example.test/',
            'HTTP_X_WC_WEBHOOK_SIGNATURE' => $signature ?? base64_encode(hash_hmac('sha256', $body, str_repeat('s', 40), true))], $body);
    }

    public function test_backfill_is_resumable_idempotent_and_requires_two_complete_passes(): void
    {
        $this->collection([$this->order()]);
        app(WooOrderSync::class)->run(1, 0);
        $this->assertDatabaseCount('commerce_orders', 1);
        $this->assertFalse(CommerceSyncState::first()->backfill_complete);
        app(WooOrderSync::class)->run(1, 0);
        $this->assertTrue(CommerceSyncState::first()->backfill_complete);
        $this->assertDatabaseCount('commerce_orders', 1);
        $this->assertFalse(app(OrderMirror::class)->metadata()['stale']);
        $this->assertStringNotContainsString('private@example.test', CommerceOrder::first()->getRawOriginal('row_data'));
    }

    public function test_newer_data_cannot_be_overwritten_by_an_older_delivery(): void
    {
        $mirror = app(OrderMirror::class);
        $mirror->store($this->order(1, '2026-11-06T11:00:00', 'completed'), $mirror->scope());
        $mirror->store($this->order(1, '2026-11-05T11:00:00', 'pending'), $mirror->scope());
        $this->assertSame('completed', $mirror->rows()[0]['status']);
    }

    public function test_provider_failure_preserves_rows_and_does_not_advance_the_watermark(): void
    {
        $mirror = app(OrderMirror::class);
        $mirror->store($this->order(), $mirror->scope());
        Http::fake(['*' => Http::response([], 503)]);
        $this->assertSame('failed', app(WooOrderSync::class)->run()['status']);
        $this->assertDatabaseCount('commerce_orders', 1);
        $this->assertNull(CommerceSyncState::first()->watermark);
        $this->assertSame('upstream_unavailable', $mirror->metadata()['error']);
    }

    public function test_authenticated_webhooks_are_durable_and_deduplicated_without_trusting_payload_status(): void
    {
        Bus::fake();
        $this->webhook($this->order())->assertStatus(202);
        $this->webhook($this->order())->assertStatus(202);
        $this->assertDatabaseCount('commerce_webhook_events', 1);
        $this->assertDatabaseCount('commerce_orders', 0);
        Http::fake(['*' => Http::response($this->order(1, '2026-11-06T11:30:00', 'completed'))]);
        app(WooOrderSync::class)->run(0, 10);
        $this->assertSame('completed', app(OrderMirror::class)->rows()[0]['status']);
        $this->assertNotNull(CommerceWebhookEvent::first()->processed_at);
    }

    public function test_forged_signatures_and_unsupported_topics_are_rejected(): void
    {
        $this->webhook($this->order(), 'order.updated', 'forged')->assertUnauthorized();
        $this->webhook($this->order(), 'product.updated')->assertStatus(422);
        $this->assertDatabaseCount('commerce_webhook_events', 0);
        Http::assertNothingSent();
    }

    public function test_a_signed_delete_header_cannot_delete_an_order_that_still_exists(): void
    {
        Bus::fake();
        $this->webhook(['id' => 1], 'order.deleted')->assertStatus(202);
        Http::fake(['*' => Http::response($this->order())]);
        app(WooOrderSync::class)->run(0);
        $this->assertCount(1, app(OrderMirror::class)->rows());
    }

    public function test_failed_webhook_refresh_is_retried_and_a_canonical_404_marks_only_the_crm_copy(): void
    {
        Bus::fake();
        $mirror = app(OrderMirror::class);
        $mirror->store($this->order(), $mirror->scope());
        $this->webhook(['id' => 1], 'order.deleted')->assertStatus(202);
        Http::fake(['*' => Http::sequence()->push([], 503)->push(['code' => 'woocommerce_rest_shop_order_invalid_id'], 404)]);
        app(WooOrderSync::class)->run(0);
        $this->assertNull(CommerceWebhookEvent::first()->processed_at);
        $this->assertCount(1, $mirror->rows());
        CommerceWebhookEvent::first()->update(['available_at' => now()]);
        app(WooOrderSync::class)->run(0);
        $this->assertCount(0, $mirror->rows());
        $this->assertDatabaseCount('commerce_orders', 1);
    }

    public function test_display_reads_only_the_crm_copy_and_hides_previous_connection_scopes(): void
    {
        $mirror = app(OrderMirror::class);
        $mirror->store($this->order(), $mirror->scope());
        $this->assertSame('1', app(WooCommerceOrders::class)->find(1)['number']);
        $this->assertCount(1, app(WooCommerceOrders::class)->tableRows(''));
        config(['services.woocommerce.key' => 'ck_replacement']);
        $this->assertCount(0, $mirror->rows());
        Http::assertNothingSent();
    }

    public function test_disabled_sync_does_not_create_state_or_call_the_store(): void
    {
        config(['order-sync.enabled' => false]);
        $this->assertSame('disabled', app(WooOrderSync::class)->run()['status']);
        $this->assertDatabaseCount('commerce_sync_states', 0);
        Http::assertNothingSent();
    }

    public function test_incremental_window_overlaps_the_previous_watermark_and_resumes_pages(): void
    {
        $mirror = app(OrderMirror::class);
        $state = $mirror->state();
        $state->update(['watermark' => '2026-11-06 11:55:00', 'backfill_complete' => true]);
        Http::fake(['*' => Http::response([$this->order()], 200, ['X-WP-TotalPages' => 3])]);
        app(WooOrderSync::class)->run(1, 0);
        $this->assertSame(2, $state->fresh()->next_page);
        $this->assertSame('2026-11-06 11:55:00', $state->fresh()->watermark->format('Y-m-d H:i:s'));
        Http::assertSent(fn ($request): bool => $request->method() === 'GET' && ($request['modified_after'] ?? null) === '2026-11-06T11:53:00'
            && $request['orderby'] === 'modified');
    }

    public function test_mirror_reads_do_not_have_the_live_two_thousand_order_ceiling(): void
    {
        $mirror = app(OrderMirror::class);
        $row = $this->order();
        $mirror->store($row, $mirror->scope());
        $record = CommerceOrder::first();
        $batch = [];
        for ($id = 2; $id <= 2001; $id++) {
            $batch[] = ['scope' => $record->scope, 'external_id' => $id, 'row_data' => $record->getRawOriginal('row_data'), 'checked_at' => now()];
        }
        foreach (array_chunk($batch, 100) as $chunk) {
            CommerceOrder::insert($chunk);
        }
        $this->assertCount(2001, $mirror->rows());
        Http::assertNothingSent();
    }

    public function test_foreign_database_targets_are_rejected_before_any_order_write(): void
    {
        config(['database.default' => 'mysql', 'database.connections.mysql.database' => 'wordpress']);
        $this->expectException(\RuntimeException::class);
        try {
            OrderMirror::assertDatabase();
        } finally {
            config(['database.default' => 'sqlite']);
        }
    }

    public function test_unsigned_registration_ping_never_enqueues_order_work(): void
    {
        $this->post('/api/v1/webhooks/woocommerce/orders', ['webhook_id' => 123])->assertOk();
        $this->assertDatabaseCount('commerce_webhook_events', 0);
        $this->assertDatabaseCount('commerce_sync_states', 0);
        Http::assertNothingSent();
    }

    public function test_a_proxy_or_missing_route_404_never_removes_a_crm_order_copy(): void
    {
        Bus::fake();
        $mirror = app(OrderMirror::class);
        $mirror->store($this->order(), $mirror->scope());
        $this->webhook(['id' => 1], 'order.deleted')->assertStatus(202);
        Http::fake(['*' => Http::response(['code' => 'rest_no_route'], 404)]);
        app(WooOrderSync::class)->run(0);
        $this->assertCount(1, $mirror->rows());
        $this->assertNull(CommerceWebhookEvent::first()->processed_at);
    }

    public function test_initial_cursor_avoids_the_mysql_timezone_epoch_boundary(): void
    {
        $this->collection([$this->order()]);
        app(WooOrderSync::class)->run(1, 0);
        Http::assertSent(fn ($request): bool => ($request['modified_after'] ?? null) === '1970-01-02T00:00:00');
    }

    public function test_a_failed_cursor_save_does_not_leak_dirty_values_into_error_recovery(): void
    {
        $mirror = app(OrderMirror::class);
        $mirror->state();
        $reject = true;
        CommerceSyncState::saving(function (CommerceSyncState $state) use (&$reject): void {
            if ($reject && $state->isDirty('window_start')) {
                $reject = false;
                throw new \RuntimeException('fixture_cursor_rejected');
            }
        });
        try {
            $this->assertSame('failed', app(WooOrderSync::class)->run()['status']);
            $state = CommerceSyncState::first();
            $this->assertNull($state->window_start);
            $this->assertSame('upstream_unavailable', $state->last_error);
            Http::assertNothingSent();
        } finally {
            CommerceSyncState::flushEventListeners();
        }
    }
}
