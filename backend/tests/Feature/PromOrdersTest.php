<?php

namespace Tests\Feature;

use App\CreateStaffUser;
use App\Models\MarketplaceConnection;
use App\Models\ShippingIntegration;
use App\RoleName;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PromOrdersTest extends TestCase
{
    use RefreshDatabase;

    private MarketplaceConnection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        config(['services.woocommerce.url' => 'https://store.example.test', 'services.woocommerce.key' => 'ck_fixture', 'services.woocommerce.secret' => 'cs_fixture']);
        $this->connection = MarketplaceConnection::create(['provider' => 'prom', 'client_label' => 'Fixture', 'api_key' => 'prom_fixture', 'revision' => 1, 'status' => 'connected']);
        Http::preventStrayRequests();
    }

    private function reader(RoleName $role = RoleName::Administrator): void
    {
        $user = app(CreateStaffUser::class)->create(['username' => 'reader', 'email' => 'reader@example.test', 'name' => 'Reader'], 'FixturePassword!', $role);
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);
    }

    private function promOrder(array $overrides = []): array
    {
        return [
            'id' => 434344744, 'date_created' => '2026-10-17T20:00:41.045442+00:00', 'status' => 'delivered',
            'client_first_name' => 'Example', 'client_last_name' => 'Buyer', 'email' => 'buyer@example.test', 'phone' => '+380000000000',
            'price' => '1 685 грн', 'full_price' => '1 685,50 грн', 'delivery_cost' => 0, 'delivery_address' => 'Kyiv',
            'payment_option' => ['name' => 'Prom payment'], 'delivery_option' => ['name' => 'Nova Poshta'],
            'payment_data' => ['type' => 'evopay', 'status' => 'paid_out', 'status_modified' => '2026-10-21T20:03:10+00:00'],
            'products' => [['name' => 'Serum', 'sku' => 'SR-1', 'quantity' => 1, 'total_price' => '1 685,50 грн']],
            ...$overrides,
        ];
    }

    private function fakeStores(array $promOrders, int $promStatus = 200): void
    {
        Http::fake([
            'store.example.test/*' => Http::response([], 200, ['X-WP-TotalPages' => 1]),
            'my.prom.ua/api/v1/orders/list*' => Http::response(['orders' => $promOrders], $promStatus),
            'my.prom.ua/api/v1/orders/434344744' => Http::response(['order' => $this->promOrder()]),
        ]);
    }

    public function test_table_includes_prom_orders_with_parsed_hryvnia_totals_and_prefixed_statuses(): void
    {
        $this->reader();
        $this->fakeStores([$this->promOrder()]);
        $this->getJson('/api/v1/orders?table=1&statuses[]=prom-delivered')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('unavailableSources', [])
            ->assertJsonPath('orders.0.source', 'prom')->assertJsonPath('orders.0.account', $this->connection->id)
            ->assertJsonPath('orders.0.total', '1685.50')->assertJsonPath('orders.0.currency', 'UAH')
            ->assertJsonPath('orders.0.statusKey', 'completed')->assertJsonPath('orders.0.paymentStatus', 'paid');
        Http::assertSent(fn (Request $request): bool => ! str_contains($request->url(), 'my.prom.ua') || ($request->method() === 'GET' && $request->hasHeader('Authorization', 'Bearer prom_fixture')));
    }

    public function test_collected_cash_on_delivery_counts_as_paid_but_delivery_alone_does_not(): void
    {
        $this->reader();
        $this->fakeStores([
            $this->promOrder(['id' => 2, 'payment_data' => null, 'delivery_provider_data' => ['unified_status' => 'delivered_cash_received']]),
            $this->promOrder(['id' => 1, 'payment_data' => null, 'delivery_provider_data' => ['unified_status' => 'delivered']]),
        ]);
        $this->getJson('/api/v1/orders?table=1&sort=number&direction=desc')->assertOk()
            ->assertJsonPath('orders.0.paymentStatus', 'paid')->assertJsonPath('orders.1.paymentStatus', 'unrecorded');
    }

    public function test_unreachable_prom_keeps_woocommerce_orders_and_reports_the_missing_source(): void
    {
        $this->reader();
        $this->fakeStores([], 500);
        $this->getJson('/api/v1/orders?table=1')->assertOk()->assertJsonPath('total', 0)->assertJsonPath('unavailableSources', ['prom']);
    }

    public function test_unrecognised_prom_amount_is_never_guessed(): void
    {
        $this->reader();
        $this->fakeStores([$this->promOrder(['full_price' => '$1,685'])]);
        $this->getJson('/api/v1/orders?table=1')->assertOk()->assertJsonPath('total', 0)->assertJsonPath('unavailableSources', ['prom']);
    }

    public function test_overview_counts_prom_orders(): void
    {
        $this->travelTo('2026-10-20 12:00:00');
        $this->reader();
        $this->fakeStores([$this->promOrder()]);
        $this->getJson('/api/v1/orders/overview')->assertOk()->assertJsonPath('groups.0.currency', 'UAH')
            ->assertJsonPath('groups.0.orderValue', '1685.5000')->assertJsonPath('groups.0.paidCount', 1);
    }

    public function test_prom_detail_is_read_only_and_limited_to_order_readers(): void
    {
        $this->reader();
        $this->fakeStores([]);
        $this->getJson("/api/v1/orders/prom/{$this->connection->id}/434344744")->assertOk()
            ->assertJsonPath('billing.email', 'buyer@example.test')->assertJsonPath('lines.0.total', '1685.50');
        $this->getJson('/api/v1/orders/prom/999/434344744')->assertNotFound();
    }

    public function test_detail_steps_use_prom_and_nova_poshta_tracking_dates(): void
    {
        $this->reader();
        ShippingIntegration::create(['provider' => 'nova_poshta', 'api_key' => str_repeat('a', 32), 'revision' => 1]);
        $order = $this->promOrder(['delivery_provider_data' => ['provider' => 'nova_poshta', 'declaration_number' => '20451533160683', 'unified_status' => 'delivered']]);
        Http::fake([
            'my.prom.ua/api/v1/orders/434344744' => Http::response(['order' => $order]),
            'api.novaposhta.ua/*' => Http::response(['success' => true, 'errors' => [], 'data' => [[
                'Status' => 'Received', 'DateCreated' => '11-09-2026 16:41:51', 'RecipientDateTime' => '14.09.2026 10:31:07', 'ActualDeliveryDate' => '2026-09-12 08:32:11',
            ]]]),
        ]);
        $this->getJson("/api/v1/orders/prom/{$this->connection->id}/434344744")->assertOk()
            ->assertJsonPath('trackingStatus', 'Received')->assertJsonPath('trackingFailed', false)
            ->assertJsonPath('timeline.0.key', 'received')->assertJsonPath('timeline.1.state', 'paid')
            ->assertJsonPath('timeline.2.key', 'ttn')->assertJsonPath('timeline.2.at', '2026-09-11T13:41:51+00:00')->assertJsonPath('timeline.2.detail', '20451533160683')
            ->assertJsonPath('timeline.3.done', true)->assertJsonPath('timeline.4.at', '2026-09-14T07:31:07+00:00')->assertJsonPath('cancelled', false);
        Http::assertSent(fn (Request $request): bool => ! str_contains($request->url(), 'novaposhta') || $request['calledMethod'] === 'getStatusDocuments');
    }

    public function test_manager_cannot_read_prom_orders(): void
    {
        $this->reader(RoleName::Manager);
        Http::fake();
        $this->getJson("/api/v1/orders/prom/{$this->connection->id}/434344744")->assertForbidden();
        Http::assertNothingSent();
    }
}
