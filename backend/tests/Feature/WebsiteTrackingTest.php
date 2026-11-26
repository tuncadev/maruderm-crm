<?php

namespace Tests\Feature;

use App\CreateStaffUser;
use App\RoleName;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebsiteTrackingTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/v1/website-tracking/report?from=2026-11-01&to=2026-11-10';

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-11-25T12:00:00Z');
        $this->seed(RolePermissionSeeder::class);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_rejects_unauthenticated_and_specialist_requests_without_fetching(): void
    {
        $this->getJson(self::ENDPOINT)->assertUnauthorized();
        $this->signIn(RoleName::SalesAgent);
        $this->getJson(self::ENDPOINT)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_returns_only_allowlisted_aggregates_and_preserves_long_ids(): void
    {
        $this->signIn(RoleName::Administrator);
        $this->configure('https://store.example.test/index.php?rest_route=/maruderm/v1/analytics/heatmap');
        Http::fake(['*' => Http::response($this->report())]);

        $this->getJson(self::ENDPOINT)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('state', 'available')
            ->assertJsonPath('campaigns.0.adId', '123456789012345671')
            ->assertJsonPath('campaigns.1.adId', '123456789012345672')
            ->assertJsonMissingPath('session_hash')
            ->assertJsonMissingPath('campaigns.0.internal');

        Http::assertSent(fn ($request): bool => $request->method() === 'GET'
            && $request->hasHeader('Authorization', 'Bearer fixture')
            && $request['rest_route'] === '/maruderm/v1/analytics/website-report'
            && $request['from'] === '2026-11-01' && $request['to'] === '2026-11-10');
    }

    public function test_ad_details_allow_only_consistent_counts_and_public_or_masked_paths(): void
    {
        $this->signIn(RoleName::Administrator);
        $this->configure('https://store.example.test/wp-json/maruderm/v1/analytics/heatmap');
        $data = $this->report();
        $data['campaigns'][0]['details'] = [
            'pageViews' => 2, 'onePage' => 0, 'twoPages' => 1, 'threePlusPages' => 0, 'bounces' => 0,
            'productViews' => 1, 'addToCart' => 1, 'session_hash' => 'hidden',
            'landingPages' => [['path' => '/tovar/serum', 'sessions' => 1, 'visitor' => 'hidden']],
            'nextPages' => [['path' => '/checkout', 'sessions' => 1]],
        ];
        $data['campaigns'][1]['details'] = $data['campaigns'][0]['details'];
        $data['campaigns'][1]['details']['nextPages'][0]['path'] = '/account/order/123';
        Http::fake(['*' => Http::response($data)]);

        $this->getJson(self::ENDPOINT)->assertOk()
            ->assertJsonPath('campaigns.0.details.pageViews', 2)
            ->assertJsonPath('campaigns.0.details.landingPages.0.path', '/tovar/serum')
            ->assertJsonPath('campaigns.0.details.nextPages.0.path', '/checkout')
            ->assertJsonMissingPath('campaigns.0.details.session_hash')
            ->assertJsonMissingPath('campaigns.0.details.landingPages.0.visitor')
            ->assertJsonMissingPath('campaigns.1.details')
            ->assertJsonPath('campaigns.1.sessions', 1);
    }

    public function test_distinguishes_configuration_or_upstream_failure_from_zero_traffic(): void
    {
        $this->signIn(RoleName::Root);
        $this->getJson(self::ENDPOINT)->assertOk()->assertExactJson(['state' => 'not_configured']);
        $this->getJson('/api/v1/website-tracking/report?from=2024-01-01&to=2026-11-25')->assertUnprocessable();
        Http::assertNothingSent();

        $this->configure('https://store.example.test/wp-json/maruderm/v1/analytics/heatmap');
        Http::fake(['*' => Http::response([], 302, ['Location' => 'https://other.example.test'])]);
        $this->getJson(self::ENDPOINT)->assertOk()->assertExactJson(['state' => 'unavailable']);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => str_starts_with($request->url(), 'https://store.example.test/wp-json/maruderm/v1/analytics/website-report?'));
    }

    public function test_long_period_requests_only_retained_coverage_without_creating_old_zeros(): void
    {
        $this->signIn(RoleName::Administrator);
        $this->configure('https://store.example.test/wp-json/maruderm/v1/analytics/heatmap');
        $source = $this->report();
        $source['from'] = '2026-08-27';
        $source['to'] = '2026-11-24';
        Http::fake(['*' => Http::response($source)]);
        $this->getJson('/api/v1/website-tracking/report?from=2025-11-25&to=2026-11-24')
            ->assertOk()->assertJsonPath('from', '2025-11-25')->assertJsonPath('partial', true)
            ->assertJsonPath('availableFrom', '2026-08-27')->assertJsonCount(1, 'daily')
            ->assertJsonPath('daily.0.date', '2026-11-01');
        Http::assertSent(fn ($request): bool => $request['from'] === '2026-08-27' && $request['to'] === '2026-11-24');
    }

    public function test_rejects_number_in_place_of_campaign_identifier(): void
    {
        $this->signIn(RoleName::Administrator);
        $this->configure('https://store.example.test/wp-json/maruderm/v1/analytics/heatmap');
        $data = $this->report();
        $data['campaigns'][0]['adId'] = 123456789012345671;
        Http::fake(['*' => Http::response($data)]);
        $this->getJson(self::ENDPOINT)->assertOk()->assertExactJson(['state' => 'unavailable']);
    }

    public function test_website_orders_use_full_range_and_return_only_safe_counts(): void
    {
        $this->signIn(RoleName::Administrator);
        $this->configure('https://store.example.test/index.php?rest_route=/maruderm/v1/analytics/heatmap');
        $traffic = $this->report();
        $traffic['from'] = '2026-08-27';
        $traffic['to'] = '2026-11-24';
        Http::fake(function ($request) use ($traffic) {
            if ($request['rest_route'] !== '/maruderm/v1/analytics/website-order-report') {
                return Http::response($traffic);
            }

            return Http::response([
                'state' => 'available', 'from' => '2025-11-25', 'to' => '2026-11-24', 'timezone' => 'Europe/Kyiv',
                'buyers' => ['guest' => ['orders' => 4, 'completed' => 2, 'email' => 'discard'],
                    'accountLinked' => ['orders' => 1, 'completed' => 1], 'unknown' => ['orders' => 0, 'completed' => 0]],
                'socials' => [['site' => 'instagram', 'orders' => 2, 'completed' => 1, 'order_ids' => [42]]],
                'attribution' => ['attributedOrders' => 2, 'unattributedOrders' => 3],
            ]);
        });

        $this->getJson('/api/v1/website-tracking/report?from=2025-11-25&to=2026-11-24')->assertOk()
            ->assertJsonPath('socials.0.sessions', 2)
            ->assertJsonPath('channels.0.checkoutCompleted', 1)
            ->assertJsonPath('orderStats.buyers.guest.completed', 2)
            ->assertJsonPath('orderStats.socials.0.completed', 1)
            ->assertJsonMissingPath('orderStats.buyers.signedIn')
            ->assertJsonMissingPath('orderStats.buyers.guest.email')
            ->assertJsonMissingPath('orderStats.socials.0.order_ids');
        Http::assertSent(fn ($request): bool => $request['rest_route'] === '/maruderm/v1/analytics/website-order-report'
            && $request['from'] === '2025-11-25' && $request['to'] === '2026-11-24'
            && $request->method() === 'GET' && $request->hasHeader('Authorization', 'Bearer fixture'));
        Http::assertSentCount(2);
    }

    public function test_failed_order_reader_does_not_hide_available_traffic(): void
    {
        $this->signIn(RoleName::Administrator);
        $this->configure('https://store.example.test/wp-json/maruderm/v1/analytics/heatmap');
        Http::fake(fn ($request) => str_contains($request->url(), 'website-order-report')
            ? Http::response([], 503) : Http::response($this->report()));
        $this->getJson(self::ENDPOINT)->assertOk()
            ->assertJsonPath('state', 'available')
            ->assertJsonPath('summary.sessions', 2)
            ->assertJsonPath('orderStats.state', 'unavailable');
    }

    private function configure(string $url): void
    {
        config(['services.website_visits.url' => $url, 'services.website_visits.key' => 'fixture']);
    }

    private function signIn(RoleName $role): void
    {
        $user = app(CreateStaffUser::class)->create(['username' => 'tracking', 'email' => 'tracking@example.test', 'name' => 'Tracking'], 'FixturePassword!', $role);
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);
    }

    private function report(): array
    {
        return [
            'from' => '2026-11-01', 'to' => '2026-11-10', 'timezone' => 'Europe/Kyiv', 'partial' => false,
            'availableFrom' => '2026-08-27', 'session_hash' => 'discard',
            'summary' => ['sessions' => 2, 'pageViews' => 3, 'engaged' => 1, 'tagged' => 2, 'productViews' => 1, 'addToCart' => 1, 'checkoutStarted' => 1, 'checkoutCompleted' => 0],
            'daily' => [['date' => '2026-11-01', 'sessions' => 2, 'tagged' => 2]],
            'channels' => [['source' => 'ig', 'medium' => 'paid_social', 'sessions' => 2, 'checkoutStarted' => 1, 'checkoutCompleted' => 1]],
            'socials' => [['site' => 'instagram', 'sessions' => 2]],
            'landingPages' => [['path' => '/catalog', 'sessions' => 2, 'addToCart' => 1, 'checkoutStarted' => 1]],
            'campaigns' => array_map(fn (string $id): array => [
                'source' => 'ig', 'medium' => 'paid_social', 'campaign' => 'Fixture', 'campaignId' => '123456789012345670',
                'adId' => $id, 'sessions' => 1, 'checkoutStarted' => 0, 'checkoutCompleted' => 0, 'internal' => 'discard',
            ], ['123456789012345671', '123456789012345672']),
        ];
    }
}
