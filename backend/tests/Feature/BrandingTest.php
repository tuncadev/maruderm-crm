<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BrandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_branding_uses_wordpress_values_and_caches_the_response(): void
    {
        config(['services.wordpress.branding_url' => 'https://wp.example.test/branding', 'services.wordpress.crm_key' => null]);
        Cache::flush();
        Http::preventStrayRequests();
        Http::fake(['https://wp.example.test/branding' => Http::response([
            'name' => 'Store from WordPress',
            'logoUrl' => 'https://wp.example.test/uploads/logo.svg',
            'private' => 'must-not-be-forwarded',
        ])]);

        $expected = [
            'name' => 'Store from WordPress',
            'logoUrl' => 'https://wp.example.test/uploads/logo.svg',
        ];

        $this->getJson('/api/v1/branding')->assertOk()->assertExactJson($expected);
        $this->getJson('/api/v1/branding')->assertOk()->assertExactJson($expected);
        Http::assertSentCount(1);
    }

    public function test_wordpress_failure_returns_a_safe_response(): void
    {
        config(['services.wordpress.branding_url' => 'https://wp.example.test/unavailable', 'services.wordpress.crm_key' => null,
            'services.woocommerce.url' => null]);
        Cache::flush();
        Http::preventStrayRequests();
        Http::fake(['https://wp.example.test/unavailable' => Http::response('private server detail', 500)]);

        $this->getJson('/api/v1/branding')->assertStatus(503)
            ->assertExactJson(['code' => 'branding_unavailable']);
    }

    public function test_missing_logo_allows_the_wordpress_name_to_be_used(): void
    {
        config(['services.wordpress.branding_url' => 'https://wp.example.test/no-logo', 'services.wordpress.crm_key' => null,
            'services.woocommerce.url' => null]);
        Cache::flush();
        Http::preventStrayRequests();
        Http::fake(['https://wp.example.test/no-logo' => Http::response(['name' => 'Another store'])]);

        $this->getJson('/api/v1/branding')->assertOk()
            ->assertExactJson(['name' => 'Another store', 'logoUrl' => null]);
    }

    public function test_branding_prefers_the_keyed_wordpress_bridge(): void
    {
        config(['services.woocommerce.url' => 'https://wp.example.test', 'services.wordpress.crm_key' => str_repeat('k', 40),
            'services.wordpress.branding_url' => null]);
        Cache::flush();
        Http::preventStrayRequests();
        Http::fake(['https://wp.example.test/wp-json/ecommerce-crm/v1/site' => Http::response([
            'name' => 'Bridge store', 'logoUrl' => 'https://wp.example.test/logo.png', 'timezone' => 'Europe/Kyiv',
        ])]);

        $this->getJson('/api/v1/branding')->assertOk()
            ->assertExactJson(['name' => 'Bridge store', 'logoUrl' => 'https://wp.example.test/logo.png']);
        Http::assertSent(fn ($request) => $request->hasHeader('X-CRM-Key', str_repeat('k', 40)));
    }

    public function test_branding_falls_back_to_the_public_wordpress_index_without_the_crm_plugins(): void
    {
        config(['services.woocommerce.url' => 'https://wp.example.test', 'services.wordpress.crm_key' => str_repeat('k', 40),
            'services.wordpress.branding_url' => null]);
        Cache::flush();
        Http::preventStrayRequests();
        Http::fake([
            'https://wp.example.test/wp-json/ecommerce-crm/v1/site' => Http::response(['code' => 'rest_no_route'], 404),
            'https://wp.example.test/wp-json/' => Http::response(['name' => 'Public store', 'site_logo' => 0,
                'site_icon_url' => 'https://wp.example.test/uploads/icon.png', 'routes' => ['private' => 'not-forwarded']]),
        ]);

        $this->getJson('/api/v1/branding')->assertOk()
            ->assertExactJson(['name' => 'Public store', 'logoUrl' => 'https://wp.example.test/uploads/icon.png']);
    }

    public function test_public_fallback_prefers_the_storefront_header_logo_over_the_site_icon(): void
    {
        config(['services.woocommerce.url' => 'https://wp.example.test', 'services.wordpress.crm_key' => null,
            'services.wordpress.branding_url' => null]);
        Cache::flush();
        Http::preventStrayRequests();
        Http::fake([
            'https://wp.example.test/graphql' => Http::response(['data' => ['marudermSiteChrome' => [
                'logoUrl' => 'https://wp.example.test/uploads/logo-5.png']]]),
            'https://wp.example.test/wp-json/' => Http::response(['name' => 'Public store', 'site_logo' => 0,
                'site_icon_url' => 'https://wp.example.test/uploads/icon.png']),
        ]);

        $this->getJson('/api/v1/branding')->assertOk()
            ->assertExactJson(['name' => 'Public store', 'logoUrl' => 'https://wp.example.test/uploads/logo-5.png']);
    }
}
