<?php

namespace Tests\Feature;

use App\CreateStaffUser;
use App\Models\StoreIntegration;
use App\RoleName;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WooCommerceIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        config(['services.woocommerce.url' => 'https://env.example.test', 'services.woocommerce.key' => 'ck_env', 'services.woocommerce.secret' => 'cs_env']);
        Http::preventStrayRequests();
    }

    private function actAs(RoleName $role): void
    {
        $user = app(CreateStaffUser::class)->create(['username' => 'staff', 'email' => 'staff@example.test', 'name' => 'Staff'], 'FixturePassword!', $role);
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);
    }

    private function input(array $changes = []): array
    {
        return array_replace([
            'store_url' => 'https://store.example.test', 'consumer_key' => 'ck_'.str_repeat('a', 40), 'consumer_secret' => 'cs_'.str_repeat('b', 40),
            'webhook_secret' => '', 'revision' => 0,
            'settings' => ['order_source' => 'Website', 'api_version' => 'wc/v3',
                'sync' => ['products' => true, 'stock' => true, 'prices' => true, 'images' => true, 'variations' => true],
                'webhooks' => ['order_status' => false, 'stock' => false],
                'payment_methods' => ['bacs' => 'bank_transfer'], 'delivery_methods' => ['nova_poshta_shipping:1' => 'nova_poshta']],
            'bank_accounts' => [['account_name' => 'Example Ltd', 'bank_name' => 'Bank', 'account_number' => '', 'iban' => 'ua21 3223 1300 0002 6007 2335 6600 1', 'bic' => '', 'country_code' => 'ua']],
        ], $changes);
    }

    public function test_only_root_manages_store_settings(): void
    {
        $this->actAs(RoleName::Administrator);
        $this->getJson('/api/v1/store-integrations/woocommerce')->assertForbidden();
        $this->putJson('/api/v1/store-integrations/woocommerce', $this->input())->assertForbidden();
    }

    public function test_saved_credentials_are_encrypted_hidden_and_preferred_over_environment(): void
    {
        $this->actAs(RoleName::Root);
        $response = $this->putJson('/api/v1/store-integrations/woocommerce', $this->input())->assertOk()
            ->assertJsonPath('source', 'database')->assertJsonPath('hasSecret', true)
            ->assertJsonPath('bankAccounts.0.iban', 'UA213223130000026007233566001')->assertJsonPath('bankAccounts.0.country_code', 'UA');
        $this->assertStringNotContainsString(str_repeat('b', 40), $response->getContent());
        $this->assertStringNotContainsString(str_repeat('a', 40), $response->getContent());
        $raw = DB::table('store_integrations')->first();
        $this->assertStringNotContainsString('ck_', $raw->consumer_key);
        $this->assertStringNotContainsString('Example Ltd', $raw->bank_accounts);

        Http::fake(['https://store.example.test/*' => Http::response([['id' => 1]])]);
        $this->postJson('/api/v1/store-integrations/woocommerce/test')->assertOk()->assertJsonPath('status', 'connected');
        Http::assertNotSent(fn ($request) => str_starts_with($request->url(), 'https://env.example.test'));
        Http::assertSent(fn ($request) => $request->method() === 'GET');

        $this->putJson('/api/v1/store-integrations/woocommerce', $this->input(['revision' => 0]))->assertConflict();
    }

    public function test_store_options_never_return_gateway_settings(): void
    {
        $this->actAs(RoleName::Root);
        Http::fake([
            'https://env.example.test/wp-json/wc/v3/payment_gateways*' => Http::response([['id' => 'hutko', 'title' => 'Card', 'method_title' => 'Hutko', 'enabled' => true, 'settings' => ['secret_key' => ['value' => 'private-gateway-secret']]]]),
            'https://env.example.test/wp-json/wc/v3/shipping/zones/1/methods*' => Http::response([['instance_id' => 1, 'method_id' => 'nova_poshta_shipping', 'title' => 'Nova Poshta', 'enabled' => true]]),
            'https://env.example.test/wp-json/wc/v3/shipping/zones*' => Http::response([['id' => 1, 'name' => 'Ukraine']]),
        ]);
        $response = $this->getJson('/api/v1/store-integrations/woocommerce/options')->assertOk()
            ->assertJsonPath('paymentMethods.0.id', 'hutko')->assertJsonPath('deliveryMethods.0.id', 'nova_poshta_shipping:1');
        $this->assertStringNotContainsString('private-gateway-secret', $response->getContent());
    }

    public function test_products_are_allow_listed_and_limited_to_store_readers(): void
    {
        $this->actAs(RoleName::Manager);
        $this->getJson('/api/v1/products')->assertForbidden();
    }

    public function test_administrator_reads_products_with_safe_fields(): void
    {
        $this->actAs(RoleName::Administrator);
        Http::fake([
            'https://env.example.test/wp-json/wc/v3/settings/general/woocommerce_currency*' => Http::response(['value' => 'UAH']),
            'https://env.example.test/wp-json/wc/v3/products*' => Http::response([[
                'id' => 5, 'name' => 'Cream', 'sku' => 'CR-1', 'type' => 'simple', 'status' => 'publish', 'price' => '100', 'stock_status' => 'instock',
                'manage_stock' => true, 'stock_quantity' => 3, 'categories' => [['name' => 'Face']],
                'images' => [['src' => 'https://store.example.test/a.jpg', 'alt' => 'A'], ['src' => 'javascript:alert(1)']],
                'meta_data' => [['value' => 'private-meta']],
            ]], 200, ['X-WP-Total' => 1, 'X-WP-TotalPages' => 1]),
        ]);
        $response = $this->getJson('/api/v1/products')->assertOk()->assertJsonPath('currency', 'UAH')
            ->assertJsonPath('products.0.stockQuantity', 3)->assertJsonCount(1, 'products.0.images');
        $this->assertStringNotContainsString('private-meta', $response->getContent());
        $this->assertNull(StoreIntegration::find('woocommerce'));
    }
}
