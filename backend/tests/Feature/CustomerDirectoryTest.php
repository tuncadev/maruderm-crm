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

class CustomerDirectoryTest extends TestCase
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
        $user = app(CreateStaffUser::class)->create(['username' => 'customers', 'email' => 'customers@example.test', 'name' => 'Customers'], 'FixturePassword!', $role);
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);
    }

    private function order(int $id, string $status, string $total, string $created, string $city, ?string $paid = null, string $phone = '', string $name = 'Fixture'): array
    {
        return ['id' => $id, 'number' => (string) $id, 'status' => $status, 'currency' => 'UAH', 'total' => $total,
            'date_created_gmt' => $created, 'date_paid_gmt' => $paid, 'billing' => ['first_name' => $name, 'city' => $city, 'phone' => $phone, 'email' => ''],
            'line_items' => [['name' => 'Serum', 'sku' => 'S-1', 'quantity' => 2, 'total' => $total]], 'payment_method_title' => 'Cash on delivery',
            'shipping_lines' => [], 'meta_data' => []];
    }

    public function test_customers_are_private_and_specialists_are_denied(): void
    {
        $this->getJson('/api/v1/customers')->assertUnauthorized();
        $this->signIn(RoleName::WarehouseOperator);
        $this->getJson('/api/v1/customers')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_customers_are_joined_by_phone_and_segmented(): void
    {
        $this->signIn();
        Http::fake(['*' => Http::response([
            $this->order(1, 'completed', '100.00', '2026-05-01T09:00:00', 'Kyiv', null, '+380 67 123 4567', 'Olena'),
            $this->order(2, 'completed', '60.00', '2026-06-01T09:00:00', 'Kyiv', null, '0671234567', 'Olena K'),
            $this->order(3, 'processing', '40.00', '2026-10-27T09:00:00', 'Lviv', null, '0501112233', 'Ivan'),
            $this->order(4, 'cancelled', '10.00', '2026-10-20T09:00:00', 'Odesa', null, '', 'Petro'),
        ], 200, ['X-WP-TotalPages' => 1])]);

        $response = $this->getJson('/api/v1/customers?sort=spend')->assertOk()
            ->assertJsonPath('totals.customers', 3)->assertJsonPath('totals.buyers', 2)->assertJsonPath('totals.repeat', 1)
            ->assertJsonPath('customers.0.name', 'Olena K')->assertJsonPath('customers.0.orders', 2)
            ->assertJsonPath('customers.0.spend', '160.0000')->assertJsonPath('customers.0.segment', 'atRisk')
            ->assertJsonPath('customers.1.segment', 'new')->assertJsonMissingPath('customers.0.orderList');
        $id = $response->json('customers.0.id');

        $this->getJson('/api/v1/customers?segment=new')->assertOk()->assertJsonPath('total', 2);
        $this->getJson('/api/v1/customers?search=4567')->assertOk()->assertJsonPath('total', 1);
        $this->getJson("/api/v1/customers/$id")->assertOk()->assertJsonCount(2, 'orders')
            ->assertJsonPath('orders.0.number', '2')->assertJsonPath('products.0.quantity', 4);
        $this->getJson('/api/v1/customers/0000000000000000')->assertNotFound();
    }
}
