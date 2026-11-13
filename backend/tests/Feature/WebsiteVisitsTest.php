<?php

namespace Tests\Feature;

use App\WebsiteVisits;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebsiteVisitsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::preventStrayRequests();
    }

    public function test_missing_configuration_does_not_fetch_or_invent_zero_visits(): void
    {
        $this->assertSame(['state' => 'not_configured'], app(WebsiteVisits::class)->get('2026-11-01', '2026-11-10'));
        Http::assertNothingSent();
    }

    public function test_read_is_authenticated_preserves_rest_route_and_only_returns_validated_aggregates(): void
    {
        config(['services.website_visits.url' => 'https://store.example.test/index.php?rest_route=/maruderm/v1/analytics/heatmap', 'services.website_visits.key' => 'fixture']);
        $cells = array_fill(0, 7, array_fill(0, 24, 0));
        $cells[0][10] = 20;
        Http::fake(['*' => Http::response(['from' => '2026-11-01', 'to' => '2026-11-10', 'timezone' => 'Europe/Kyiv',
            'metric' => 'recorded_sessions', 'cells' => $cells, 'partial' => false, 'availableFrom' => '2026-08-15', 'secret_metadata' => 'excluded'])]);
        $data = app(WebsiteVisits::class)->get('2026-11-01', '2026-11-10');
        $this->assertSame('available', $data['state']);
        $this->assertSame(20, $data['cells'][0][10]);
        $this->assertArrayNotHasKey('secret_metadata', $data);
        Http::assertSent(fn ($request): bool => $request->method() === 'GET'
            && $request->hasHeader('Authorization', 'Bearer fixture')
            && $request['rest_route'] === '/maruderm/v1/analytics/heatmap'
            && $request['from'] === '2026-11-01' && $request['to'] === '2026-11-10');
    }

    public function test_bad_auth_redirects_and_malformed_counts_fail_as_unknown(): void
    {
        config(['services.website_visits.url' => 'https://store.example.test/heatmap', 'services.website_visits.key' => 'fixture']);
        Http::fake(['*' => Http::sequence()->push([], 401)->push([], 302)->push(['cells' => [[-1]]])]);
        foreach (['2026-11-01', '2026-11-02', '2026-11-03'] as $from) {
            $this->assertSame(['state' => 'unavailable'], app(WebsiteVisits::class)->get($from, '2026-11-10'));
        }
    }
}
