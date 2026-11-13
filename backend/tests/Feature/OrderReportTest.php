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

class OrderReportTest extends TestCase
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
        $user = app(CreateStaffUser::class)->create(['username' => 'reports', 'email' => 'reports@example.test', 'name' => 'Reports'], 'FixturePassword!', $role);
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);
    }

    private function order(int $id, string $status, string $total, string $created, string $city, ?string $paid = null): array
    {
        return ['id' => $id, 'number' => (string) $id, 'status' => $status, 'currency' => 'UAH', 'total' => $total,
            'date_created_gmt' => $created, 'date_paid_gmt' => $paid, 'billing' => ['first_name' => 'Fixture', 'city' => $city],
            'line_items' => [['name' => 'Serum', 'sku' => 'S-1', 'quantity' => 2, 'total' => $total]], 'payment_method_title' => 'Cash on delivery',
            'shipping_lines' => [], 'meta_data' => []];
    }

    public function test_report_is_private_and_specialists_are_denied(): void
    {
        $this->getJson('/api/v1/orders/report?from=2026-10-22&to=2026-10-28')->assertUnauthorized();
        $this->signIn(RoleName::Manager);
        $this->getJson('/api/v1/orders/report?from=2026-10-22&to=2026-10-28')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_report_rejects_future_and_overlong_ranges(): void
    {
        $this->signIn();
        $this->getJson('/api/v1/orders/report?from=2026-10-22&to=2026-10-29')->assertUnprocessable();
        $this->getJson('/api/v1/orders/report?from=2025-01-01&to=2026-10-28')->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_report_aggregates_the_range_and_the_previous_range(): void
    {
        $this->signIn();
        Http::fake(['*' => Http::response([
            $this->order(1, 'processing', '100.00', '2026-10-27T09:00:00', 'Kyiv', '2026-10-27T09:05:00'),
            $this->order(2, 'cancelled', '40.00', '2026-10-26T09:00:00', 'Lviv'),
            $this->order(3, 'pending', '50.50', '2026-10-23T09:00:00', 'kyiv'),
            $this->order(4, 'completed', '30.00', '2026-10-18T09:00:00', 'Odesa', '2026-10-18T09:00:00'),
        ], 200, ['X-WP-TotalPages' => 1])]);

        $this->getJson('/api/v1/orders/report?from=2026-10-22&to=2026-10-28')->assertOk()
            ->assertJsonPath('days', 7)
            ->assertJsonPath('current.orders', 3)->assertJsonPath('current.sales', 2)->assertJsonPath('current.lost', 1)
            ->assertJsonPath('current.value', '150.5000')->assertJsonPath('current.paid', 1)
            ->assertJsonPath('previous.sales', 1)->assertJsonPath('previous.value', '30.0000')
            ->assertJsonPath('daily.5.value', '100.0000')->assertJsonPath('daily.3.previous', '30.0000')
            ->assertJsonPath('daily.5.orderCount', 1)->assertJsonPath('daily.5.orders.0.number', '1')
            ->assertJsonPath('daily.5.orders.0.products.0.name', 'Serum')
            ->assertJsonPath('daily.4.orderCount', 1)->assertJsonPath('daily.4.value', '0.0000')
            ->assertJsonPath('daily.0.orderCount', 0)->assertJsonPath('daily.0.orders', [])
            ->assertJsonPath('heatmap.1.11.count', 1)->assertJsonPath('heatmap.1.11.value', '100.0000')
            ->assertJsonPath('heatmap.1.11.orders.0.number', '1')
            ->assertJsonPath('heatmap.0.11.count', 1)->assertJsonPath('heatmap.0.11.value', '0.0000')
            ->assertJsonPath('heatmap.0.0.count', 0)->assertJsonPath('heatmap.0.0.orders', [])
            ->assertJsonPath('products.0.value', '150.5000')->assertJsonPath('products.0.quantity', 4)
            ->assertJsonPath('cities.0.count', 2)->assertJsonPath('sources.0.source', 'woocommerce')
            ->assertJsonPath('customers.returning', 1);
    }

    public function test_calendar_previews_are_bounded_and_keep_date_currency_and_field_boundaries(): void
    {
        $this->signIn();
        $rows = [];
        for ($id = 1; $id <= 7; $id++) {
            $row = $this->order($id, 'processing', '10.00', '2026-10-22T22:30:00', 'Kyiv');
            $row['line_items'] = array_fill(0, 4, $row['line_items'][0]);
            $rows[] = $row;
        }
        $foreign = $this->order(8, 'processing', '90.00', '2026-10-22T22:30:00', 'Kyiv');
        $foreign['currency'] = 'USD';
        $rows[] = $foreign;
        $rows[] = $this->order(9, 'processing', '50.00', '2026-10-21T12:00:00', 'Kyiv');
        Http::fake(['*' => Http::response($rows, 200, ['X-WP-TotalPages' => 1])]);

        $response = $this->getJson('/api/v1/orders/report?from=2026-10-22&to=2026-10-28&currency=UAH')->assertOk()
            ->assertJsonPath('daily.0.orderCount', 0)
            ->assertJsonPath('daily.1.date', '2026-10-23')
            ->assertJsonPath('daily.1.orderCount', 7)
            ->assertJsonPath('daily.1.value', '70.0000')
            ->assertJsonCount(7, 'heatmap')->assertJsonCount(24, 'heatmap.4')
            ->assertJsonPath('heatmap.4.1.count', 7)->assertJsonPath('heatmap.4.1.value', '70.0000')
            ->assertJsonCount(5, 'heatmap.4.1.orders')
            ->assertJsonCount(5, 'daily.1.orders')
            ->assertJsonCount(3, 'daily.1.orders.0.products')
            ->assertJsonPath('daily.1.orders.0.productCount', 4);
        $this->assertEqualsCanonicalizing(
            ['number', 'source', 'statusKey', 'total', 'products', 'productCount'],
            array_keys($response->json('daily.1.orders.0')),
        );
        $this->assertEqualsCanonicalizing(['name', 'quantity'], array_keys($response->json('daily.1.orders.0.products.0')));
    }

    public function test_visits_comparison_counts_only_completed_orders_without_changing_the_all_order_heatmap(): void
    {
        $this->signIn();
        $foreign = $this->order(5, 'completed', '90.00', '2026-10-27T09:00:00', 'Kyiv');
        $foreign['currency'] = 'USD';
        Http::fake(['*' => Http::response([
            $this->order(1, 'completed', '10.00', '2026-10-27T09:00:00', 'Kyiv'),
            $this->order(2, 'processing', '20.00', '2026-10-27T09:00:00', 'Kyiv'),
            $this->order(3, 'cancelled', '30.00', '2026-10-27T09:00:00', 'Kyiv'),
            $this->order(4, 'completed', '40.00', '2026-10-18T09:00:00', 'Kyiv'),
            $foreign,
        ], 200, ['X-WP-TotalPages' => 1])]);

        $this->getJson('/api/v1/orders/report?from=2026-10-22&to=2026-10-28&currency=UAH')->assertOk()
            ->assertJsonPath('heatmap.1.11.count', 3)
            ->assertJsonPath('completedHeatmap.1.11.count', 1)
            ->assertJsonPath('completedHeatmap.1.11.value', '10.0000')
            ->assertJsonCount(1, 'completedHeatmap.1.11.orders')
            ->assertJsonPath('completedHeatmap.1.11.orders.0.number', '1')
            ->assertJsonPath('completedHeatmap.0.0.count', 0);
    }
}
