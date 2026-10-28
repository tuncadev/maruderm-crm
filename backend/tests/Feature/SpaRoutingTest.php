<?php

namespace Tests\Feature;

use Tests\TestCase;

class SpaRoutingTest extends TestCase
{
    public function test_production_frontend_and_deep_routes_return_the_angular_shell(): void
    {
        $path = sys_get_temp_dir().'/crm-spa-'.bin2hex(random_bytes(8));
        mkdir($path);
        file_put_contents($path.'/index.html', '<app-root>preview</app-root>');
        $original = $this->app->publicPath();
        $this->app->usePublicPath($path);
        try {
            foreach (['/', '/login', '/users'] as $route) {
                $response = $this->get($route)->assertOk()->assertHeader('Content-Type', 'text/html; charset=UTF-8');
                $this->assertSame($path.'/index.html', $response->baseResponse->getFile()->getPathname());
            }
            $this->getJson('/api/v1/not-a-real-route')->assertNotFound()->assertJson(['message' => 'Not found.']);
        } finally {
            $this->app->usePublicPath($original);
            unlink($path.'/index.html');
            rmdir($path);
        }
    }
}
