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

class OrderOverviewTest extends TestCase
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
        $user = app(CreateStaffUser::class)->create(['username' => 'overview', 'email' => 'overview@example.test', 'name' => 'Overview'], 'FixturePassword!', $role);
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);
    }

    private function row(string $status, string $total, string $currency = 'UAH', ?string $paid = null): array
    {
        return ['id' => 1, 'status' => $status, 'total' => $total, 'currency' => $currency, 'date_created_gmt' => '2026-10-25T10:00:00', 'date_paid_gmt' => $paid];
    }

    public function test_overview_is_private_and_specialists_are_denied(): void
    {
        $this->getJson('/api/v1/orders/overview')->assertUnauthorized();
        $this->signIn(RoleName::Manager);
        $this->getJson('/api/v1/orders/overview')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_real_totals_do_not_mix_currencies_or_equate_completed_with_paid(): void
    {
        $this->signIn();
        Http::fake(['*' => Http::response([
            $this->row('keycrm-12', '100.10'), $this->row('keycrm-20', '200.20'),
            $this->row('keycrm-19', '500'), $this->row('failed', '20'), $this->row('pending', '50.30'),
            $this->row('completed', '10.00', 'EUR', '2026-10-25T11:00:00'), $this->row('checkout-draft', '999'),
        ], 200, ['X-WP-TotalPages' => 1])]);
        $this->getJson('/api/v1/orders/overview')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('groups.0.currency', 'EUR')->assertJsonPath('groups.0.orderValue', '10.0000')
            ->assertJsonPath('groups.1.currency', 'UAH')->assertJsonPath('groups.1.orderValue', '350.6000')
            ->assertJsonPath('groups.1.orderCount', 5)->assertJsonPath('groups.1.paidCount', 1)
            ->assertJsonPath('groups.1.awaitingPayment', 1)->assertJsonPath('groups.1.failed', 1)
            ->assertJsonMissingPath('groups.1.customer');
        $this->getJson('/api/v1/orders/overview')->assertOk();
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->method() === 'GET' && $request['per_page'] === 100 && isset($request['after']) && isset($request['before']));
    }

    public function test_all_upstream_pages_are_aggregated(): void
    {
        $this->signIn();
        Http::fake(['*' => Http::sequence()
            ->push([$this->row('pending', '0.10')], 200, ['X-WP-TotalPages' => 2])
            ->push([$this->row('pending', '0.20')], 200, ['X-WP-TotalPages' => 2])]);
        $this->getJson('/api/v1/orders/overview')->assertOk()->assertJsonPath('groups.0.orderValue', '0.3000');
    }

    public function test_empty_period_is_honest(): void
    {
        $this->signIn();
        Http::fake(['*' => Http::response([])]);
        $this->getJson('/api/v1/orders/overview')->assertOk()->assertExactJson([
            'period' => 'week', 'timezone' => 'Europe/Kyiv', 'from' => '2026-10-22T00:00:00+03:00',
            'until' => '2026-10-28T14:00:00+02:00', 'updatedAt' => '2026-10-28T12:00:00+00:00', 'groups' => [],
        ]);
    }

    public function test_over_limit_collection_is_not_reported_as_a_complete_overview(): void
    {
        $this->signIn();
        Http::fake(['*' => Http::response([], 200, ['X-WP-TotalPages' => 21])]);
        $this->getJson('/api/v1/orders/overview')->assertStatus(503)->assertExactJson(['code' => 'overview_unavailable']);
        Http::assertSentCount(20);
    }

    public function test_failures_and_invalid_periods_do_not_return_sample_or_partial_values(): void
    {
        $this->signIn();
        $this->getJson('/api/v1/orders/overview?period=invalid')->assertUnprocessable();
        Http::fake(['*' => Http::response('private upstream detail', 500)]);
        $this->getJson('/api/v1/orders/overview')->assertStatus(503)->assertExactJson(['code' => 'overview_unavailable']);
    }
}
