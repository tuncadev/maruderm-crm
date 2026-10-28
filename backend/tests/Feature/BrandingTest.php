<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BrandingTest extends TestCase
{
    public function test_branding_uses_wordpress_values_and_caches_the_response(): void
    {
        config(['services.wordpress.branding_url' => 'https://wp.example.test/branding']);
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
        config(['services.wordpress.branding_url' => 'https://wp.example.test/unavailable']);
        Http::fake(['https://wp.example.test/unavailable' => Http::response('private server detail', 500)]);

        $this->getJson('/api/v1/branding')->assertStatus(503)
            ->assertExactJson(['code' => 'branding_unavailable']);
    }

    public function test_missing_logo_allows_the_wordpress_name_to_be_used(): void
    {
        config(['services.wordpress.branding_url' => 'https://wp.example.test/no-logo']);
        Http::fake(['https://wp.example.test/no-logo' => Http::response(['name' => 'Another store'])]);

        $this->getJson('/api/v1/branding')->assertOk()
            ->assertExactJson(['name' => 'Another store', 'logoUrl' => null]);
    }
}
