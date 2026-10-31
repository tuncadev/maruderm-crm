<?php

namespace Tests\Feature;

use App\CreateStaffUser;
use App\Models\MarketplaceAccount;
use App\RoleName;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EvaKastaOrdersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        config(['services.woocommerce.url' => 'https://store.example.test', 'services.woocommerce.key' => 'ck_fixture', 'services.woocommerce.secret' => 'cs_fixture']);
        Http::preventStrayRequests();
        $user = app(CreateStaffUser::class)->create(['username' => 'reader', 'email' => 'reader@example.test', 'name' => 'Reader'], 'FixturePassword!', RoleName::Administrator);
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);
    }

    private function connect(): void
    {
        MarketplaceAccount::create(['provider' => 'eva', 'username' => 'fixture-seller', 'password' => 'Fixture-Secret', 'revision' => 1, 'status' => 'connected']);
        MarketplaceAccount::create(['provider' => 'kasta', 'password' => 'fixture-key', 'revision' => 1, 'status' => 'connected']);
    }

    private function fake(): void
    {
        $created = now()->subDay()->toIso8601String();
        $eva = ['id' => '8-083147915', 'status' => 7, 'created' => $created, 'updated' => $created, 'price' => '850.00',
            'customer' => ['first_name' => 'Ivan', 'last_name' => 'Buyer', 'phone' => '380000000001', 'email' => 'eva@example.test'],
            'payment' => ['method' => 'cash_on_delivery', 'status' => 'pending']];
        $evaDetail = [...$eva, 'tracking_number' => '20450000000001',
            'shipping' => ['method' => 'novaposhta_warehouse', 'price' => '0', 'address' => ['city' => 'Київ']],
            'items' => [['article' => '8682397031465', 'name' => 'Serum', 'quantity' => 2, 'price' => '425.00']]];
        $kasta = ['id' => 'K-1001', 'client' => ['first_name' => 'Olena', 'last_name' => 'Client', 'phone' => '380000000002'],
            'statuses' => [['type' => 'Created', 'created_at' => $created], ['type' => 'PaymentReceived', 'created_at' => $created], ['type' => 'SentToDelivery', 'created_at' => now()->toIso8601String()]],
            'ordered_items' => [['kind' => 'Крем', 'brand' => 'Maruderm', 'supplier_code' => 'CR-1', 'quantity' => 1, 'new_price' => 500, 'paid_price' => 450]],
            'delivery_properties' => ['type' => 'novaposhta', 'declaration_number' => '20450000000002'],
            'shipping_address' => ['city' => ['name' => 'Львів'], 'email' => 'kasta@example.test'],
            'requested_payment_method' => 'card', 'card_payment_state' => 'complete'];
        Http::fake([
            'store.example.test/*' => Http::response([], 200, ['X-WP-TotalPages' => 1]),
            'merchant-api.eva.ua/api/v1/token' => Http::response(['success' => true, 'data' => ['access' => 'fixture-token']]),
            'merchant-api.eva.ua/api/v1/orders?*' => Http::response(['success' => true, 'data' => [$eva], 'pagination' => ['count' => 1, 'page' => 1, 'page_size' => 1]]),
            'merchant-api.eva.ua/api/v1/orders/8-083147915' => Http::response(['success' => true, 'data' => $evaDetail]),
            'hub.kasta.ua/api/orders/list*' => Http::response(['items' => [$kasta], 'cursor' => 'c1', 'remains' => 0]),
        ]);
    }

    public function test_configured_marketplaces_appear_on_every_page_without_writes(): void
    {
        $this->connect();
        $this->fake();
        $this->getJson('/api/v1/orders?table=1&sort=number&direction=asc')->assertOk()
            ->assertJsonPath('total', 2)->assertJsonPath('unavailableSources', [])
            ->assertJsonPath('orders.0.source', 'eva')->assertJsonPath('orders.0.statusKey', 'completed')
            ->assertJsonPath('orders.0.total', '850.00')->assertJsonPath('orders.0.carrier', 'nova_poshta')
            ->assertJsonPath('orders.0.trackingNumber', '20450000000001')->assertJsonPath('orders.0.itemCount', 2)
            ->assertJsonPath('orders.0.paymentStatus', 'paid') // delivered cash on delivery is collected
            ->assertJsonPath('orders.1.source', 'kasta')->assertJsonPath('orders.1.total', '450.00')
            ->assertJsonPath('orders.1.paymentStatus', 'paid')->assertJsonPath('orders.1.deliveryStatus', 'in_transit');
        $this->getJson('/api/v1/orders/overview?period=week')->assertOk()->assertJsonPath('groups.0.orderCount', 2);
        $this->getJson('/api/v1/orders/eva/8-083147915')->assertOk()->assertJsonPath('lines.0.name', 'Serum')->assertJsonPath('timeline.4.done', true);
        $this->getJson('/api/v1/orders/kasta/K-1001')->assertOk()->assertJsonPath('lines.0.sku', 'CR-1')->assertJsonPath('discountTotal', '50.00');
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'kasta') ? $request->hasHeader('Authorization', 'fixture-key') : true);
        Http::assertNotSent(fn (Request $request): bool => in_array($request->method(), ['PUT', 'PATCH', 'DELETE'], true)
            || ($request->method() === 'POST' && ! str_ends_with($request->url(), '/token')));
    }

    public function test_eva_detail_uses_the_listed_order_when_the_detail_lacks_list_fields(): void
    {
        $this->connect();
        $created = now()->subDay()->toIso8601String();
        $eva = ['id' => '8-083147915', 'status' => 7, 'created' => $created, 'updated' => $created, 'price' => '850.00',
            'customer' => ['first_name' => 'Ivan', 'last_name' => 'Buyer'], 'payment' => ['method' => 'cash_on_delivery', 'status' => 'pending']];
        // The live detail carries shipping objects and lines but not every list field.
        $detail = ['id' => '8-083147915', 'tracking_number' => '20450000000001',
            'shipping' => ['method' => 'novaposhta_warehouse', 'price' => null, 'address' => ['city' => ['name' => 'Київ'], 'warehouse' => ['name' => 'Відділення 5']]],
            'items' => [['article' => '8682397031465', 'name' => 'Serum', 'quantity' => 2, 'price' => '425.00']]];
        Http::fake([
            'store.example.test/*' => Http::response([], 200, ['X-WP-TotalPages' => 1]),
            'merchant-api.eva.ua/api/v1/token' => Http::response(['success' => true, 'data' => ['access' => 'fixture-token']]),
            'merchant-api.eva.ua/api/v1/orders?*' => Http::response(['success' => true, 'data' => [$eva], 'pagination' => ['count' => 1]]),
            'merchant-api.eva.ua/api/v1/orders/8-083147915' => Http::response(['success' => true, 'data' => $detail]),
            'hub.kasta.ua/api/orders/list*' => Http::response(['items' => [], 'cursor' => null, 'remains' => 0]),
        ]);
        $this->getJson('/api/v1/orders/eva/8-083147915')->assertOk()
            ->assertJsonPath('total', '850.00')->assertJsonPath('city', 'Київ')
            ->assertJsonPath('shipping.address_1', 'Відділення 5')->assertJsonPath('shippingTotal', '0.00')
            ->assertJsonPath('lines.0.name', 'Serum');
    }

    public function test_unconfigured_marketplaces_are_hidden_and_never_called(): void
    {
        $this->fake();
        $this->getJson('/api/v1/orders?table=1')->assertOk()->assertJsonPath('total', 0)->assertJsonPath('unavailableSources', []);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'eva.ua') || str_contains($request->url(), 'kasta.ua'));
    }
}
