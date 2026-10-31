<?php

namespace Tests\Feature;

use App\CreateStaffUser;
use App\RoleName;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrderInsightsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-10-28T12:00:00Z');
        $this->seed(RolePermissionSeeder::class);
        config(['services.woocommerce.url' => 'https://store.example.test', 'services.woocommerce.key' => 'ck_fixture', 'services.woocommerce.secret' => 'cs_fixture']);
        Cache::flush();
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function signIn(RoleName $role = RoleName::Administrator): void
    {
        $user = app(CreateStaffUser::class)->create(['username' => 'insights', 'email' => 'insights@example.test', 'name' => 'Insights'], 'FixturePassword!', $role);
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);
    }

    private function order(int $id, string $status, string $total, string $created, string $city, ?string $paid = null): array
    {
        return ['id' => $id, 'number' => (string) $id, 'status' => $status, 'currency' => 'UAH', 'total' => $total,
            'date_created_gmt' => $created, 'date_paid_gmt' => $paid, 'billing' => ['first_name' => 'Fixture', 'city' => $city],
            'line_items' => [['name' => 'Serum', 'sku' => 'S-1', 'quantity' => 2]], 'payment_method_title' => 'Cash on delivery',
            'shipping_lines' => [], 'meta_data' => []];
    }

    public function test_insights_and_low_stock_are_private_and_specialists_are_denied(): void
    {
        $this->getJson('/api/v1/orders/insights')->assertUnauthorized();
        $this->getJson('/api/v1/products/stock-alerts')->assertUnauthorized();
        $this->signIn(RoleName::Manager);
        $this->getJson('/api/v1/orders/insights')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_insights_aggregate_the_current_and_previous_periods(): void
    {
        $this->signIn();
        Http::fake(['*' => Http::response([
            $this->order(1, 'processing', '100.00', '2026-10-27T09:00:00', 'Kyiv', '2026-10-27T09:05:00'),
            $this->order(2, 'pending', '50.50', '2026-10-23T09:00:00', 'kyiv'),
            $this->order(3, 'completed', '30.00', '2026-10-18T09:00:00', 'Odesa', '2026-10-18T09:00:00'),
        ], 200, ['X-WP-TotalPages' => 1])]);

        $this->getJson('/api/v1/orders/insights?period=week')->assertOk()
            ->assertJsonPath('current.count', 2)->assertJsonPath('current.value', '150.5000')
            ->assertJsonPath('previous.count', 1)->assertJsonPath('previous.value', '30.0000')
            ->assertJsonPath('cities.0.count', 2)->assertJsonPath('products.0.quantity', 4)
            ->assertJsonPath('payments.0.method', 'Cash on delivery')
            ->assertJsonPath('stuck.count', 1)->assertJsonPath('stuck.orders.0.reason', 'unpaid')
            ->assertJsonPath('heatmap.1.11', 1);
    }

    public function test_stock_alerts_split_low_from_out_of_stock_at_the_default_threshold(): void
    {
        $this->signIn();
        Http::fake(['*' => Http::response([
            ['id' => 1, 'name' => 'Two left', 'sku' => 'A', 'stock_status' => 'instock', 'manage_stock' => true, 'stock_quantity' => 2],
            ['id' => 2, 'name' => 'Plenty', 'sku' => 'B', 'stock_status' => 'instock', 'manage_stock' => true, 'stock_quantity' => 3],
            ['id' => 3, 'name' => 'Gone', 'sku' => 'C', 'stock_status' => 'outofstock', 'manage_stock' => true, 'stock_quantity' => 0],
        ], 200, ['X-WP-TotalPages' => 1])]);

        $this->getJson('/api/v1/products/stock-alerts')->assertOk()->assertJsonPath('threshold', 2)
            ->assertJsonCount(1, 'lowStock')->assertJsonPath('lowStock.0.name', 'Two left')
            ->assertJsonCount(1, 'outOfStock')->assertJsonPath('outOfStock.0.name', 'Gone');
    }
}
