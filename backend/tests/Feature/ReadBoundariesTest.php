<?php

namespace Tests\Feature;

use App\CheckboxReceipts;
use App\CreateStaffUser;
use App\CustomerIdentity;
use App\Models\MarketplaceAccount;
use App\Models\ServiceIntegration;
use App\Models\StoreIntegration;
use App\OrderDuplicates;
use App\OrderEvidence;
use App\OrderSources;
use App\OrderTimeline;
use App\RoleName;
use App\SourceIdentity;
use App\WooCommerceCatalog;
use App\WooCommerceClient;
use App\WooCommerceOrders;
use App\WordPressBridge;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class ReadBoundariesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        config(['services.woocommerce.url' => 'https://store.example.test', 'services.woocommerce.key' => 'ck_fixture', 'services.woocommerce.secret' => 'cs_fixture']);
    }

    private function signIn(RoleName $role): void
    {
        $user = app(CreateStaffUser::class)->create(['username' => 'audit', 'email' => 'audit@example.test', 'name' => 'Audit'], 'FixturePassword!', $role);
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);
    }

    public function test_audit_reads_real_events_only_for_root_and_never_exposes_metadata(): void
    {
        $this->getJson('/api/v1/audit-events')->assertUnauthorized();
        $this->signIn(RoleName::Administrator);
        $this->getJson('/api/v1/audit-events')->assertForbidden();
        $root = app(CreateStaffUser::class)->create(['username' => 'rootaudit', 'email' => 'rootaudit@example.test', 'name' => 'Root'], 'FixturePassword!', RoleName::Root);
        $this->actingAs($root)->withSession(['staff_version' => $root->auth_version]);
        DB::table('staff_events')->insert(['actor_id' => $root->id, 'user_id' => $root->id, 'action' => 'fixture_event', 'metadata' => json_encode(['secret' => 'must-not-leak']), 'created_at' => now()]);
        $response = $this->getJson('/api/v1/audit-events')->assertOk()->assertJsonPath('events.0.action', 'fixture_event');
        $this->assertStringNotContainsString('must-not-leak', $response->getContent());
        $response->assertHeader('Cache-Control', 'no-store, private');
        Http::assertNothingSent();
    }

    public function test_request_parameters_cannot_select_a_different_instance(): void
    {
        $this->signIn(RoleName::Administrator);
        $this->getJson('/api/v1/orders?tenant_id=other')->assertUnprocessable();
        $this->withHeader('X-Tenant-ID', 'other')->getJson('/api/v1/orders')->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_effective_connection_revision_and_instance_change_cache_identity(): void
    {
        $client = app(WooCommerceClient::class);
        $first = $client->identity();
        StoreIntegration::create(['provider' => 'woocommerce', 'store_url' => 'https://other.example.test', 'consumer_key' => 'ck_other', 'consumer_secret' => 'cs_other', 'revision' => 1]);
        $second = $client->identity();
        $this->assertNotSame($first, $second);
        $sources = app(OrderSources::class);
        $before = $sources->identity();
        StoreIntegration::whereKey('woocommerce')->update(['revision' => 2]);
        $this->assertNotSame($before, $sources->identity());
        config(['app.crm_instance' => 'another-instance']);
        $this->assertNotSame($second, $client->identity());
    }

    public function test_branding_bridge_refuses_unrelated_routes_before_sending_credentials(): void
    {
        try {
            app(WordPressBridge::class)->get('/wp/v2/users');
            $this->fail('Bridge route was accepted.');
        } catch (RuntimeException) {
            Http::assertNothingSent();
        }
    }

    public function test_stock_alerts_never_silently_return_the_first_thousand_products(): void
    {
        Http::fake(['*' => Http::response([], 200, ['X-WP-TotalPages' => 11])]);
        $this->expectException(RuntimeException::class);
        app(WooCommerceCatalog::class)->stockAlerts();
    }

    public function test_customer_identity_preserves_country_codes_and_scopes_name_fallbacks(): void
    {
        $row = ['source' => 'prom', 'account' => 1, 'customer' => 'Alex', 'contact' => ['phone' => '0671234567']];
        $this->assertSame(CustomerIdentity::key($row), CustomerIdentity::key([...$row, 'contact' => ['phone' => '+380671234567']]));
        $this->assertNotSame(CustomerIdentity::key($row), CustomerIdentity::key([...$row, 'contact' => ['phone' => '+48671234567']]));
        $this->assertNotSame(CustomerIdentity::key([...$row, 'contact' => []]), CustomerIdentity::key([...$row, 'contact' => [], 'account' => 2]));
    }

    public function test_duplicate_candidates_do_not_remove_orders_or_match_names_alone(): void
    {
        $row = ['id' => 1, 'source' => 'woocommerce', 'customer' => 'Alex', 'contact' => ['phone' => '+380671234567'], 'currency' => 'UAH', 'total' => '100', 'createdAt' => '2026-11-01T10:00:00Z', 'products' => [['sku' => 'SKU', 'quantity' => 1]]];
        $rows = OrderDuplicates::annotate([$row, [...$row, 'source' => 'prom', 'account' => 1]]);
        $this->assertCount(2, $rows);
        $this->assertSame($rows[0]['duplicateCandidate'], $rows[1]['duplicateCandidate']);
        $this->assertArrayNotHasKey('duplicateCandidate', OrderDuplicates::annotate([$row, [...$row, 'source' => 'prom', 'contact' => []]])[0]);
    }

    public function test_order_snapshot_reuses_complete_results_with_an_honest_timestamp(): void
    {
        Http::fake(['*' => Http::response([], 200, ['X-WP-TotalPages' => 1])]);
        $sources = app(OrderSources::class);
        $sources->tableRows();
        $first = $sources->metadata();
        $sources->tableRows();
        $this->assertSame($first, $sources->metadata());
        $this->assertTrue($first['complete']);
        Http::assertSentCount(1);
    }

    public function test_receipt_overflow_is_rejected_instead_of_cached_as_complete(): void
    {
        ServiceIntegration::create(['provider' => 'checkbox', 'credentials' => ['license_key' => 'LICENSE', 'pin_code' => '1234'], 'revision' => 1]);
        Http::fake(['*/cashier/signinPinCode' => Http::response(['access_token' => 'TOKEN']),
            '*/receipts/search*' => Http::response(['results' => array_fill(0, 100, ['type' => 'SELL', 'fiscal_code' => 'FC', 'total_sum' => 100, 'fiscal_date' => '2026-11-01T10:00:00Z'])])]);
        $this->expectException(RuntimeException::class);
        app(CheckboxReceipts::class)->between(now()->toImmutable()->subDay(), now()->toImmutable());
    }

    public function test_overview_uses_the_same_completed_cod_settlement_rule_as_the_order_table(): void
    {
        $order = ['id' => 1, 'status' => 'completed', 'currency' => 'UAH', 'total' => '100', 'date_created_gmt' => '2026-11-01T10:00:00', 'payment_method' => 'cod'];
        $this->assertSame('paid', OrderEvidence::wooPayment($order));
        Http::fake(['*' => Http::response([$order], 200, ['X-WP-TotalPages' => 1])]);
        $rows = app(WooCommerceOrders::class)->overviewRows('2026-11-01T00:00:00Z', '2026-11-02T00:00:00Z');
        $this->assertTrue($rows[0]['paid']);
    }

    public function test_explicit_paid_stage_is_also_paid_in_the_order_timeline(): void
    {
        $order = ['status' => 'keycrm-20', 'payment_method' => 'bacs'];
        $timeline = app(OrderTimeline::class)->woocommerce($order, 'paid', 'bank_transfer');
        $this->assertTrue($timeline['timeline'][1]['done']);
        $this->assertSame('paid', $timeline['timeline'][1]['state']);
    }

    public function test_replaced_provider_credentials_cannot_reuse_a_same_revision_cache(): void
    {
        $item = MarketplaceAccount::create(['provider' => 'rozetka', 'username' => 'fixture', 'password' => 'first', 'revision' => 1]);
        $first = SourceIdentity::integration($item);
        $item->password = 'replacement';
        $item->save();
        $this->assertNotSame($first, SourceIdentity::integration($item));
    }
}
