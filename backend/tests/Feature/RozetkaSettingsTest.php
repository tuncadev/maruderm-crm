<?php

namespace Tests\Feature;

use App\CreateStaffUser;
use App\Models\MarketplaceAccount;
use App\RoleName;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RozetkaSettingsTest extends TestCase
{
    use RefreshDatabase;

    private string $base = '/api/v1/marketplace-integrations/rozetka';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Http::preventStrayRequests();
    }

    private function actAs(RoleName $role = RoleName::Root): void
    {
        $user = app(CreateStaffUser::class)->create(['username' => 'seller', 'email' => 'seller@example.test', 'name' => 'Seller'], 'FixturePassword!', $role);
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);
    }

    private function input(array $changes = []): array
    {
        return ['username' => 'fixture-seller', 'password' => 'Fixture-Secret', 'settings' => ['content_language' => 'uk'], 'revision' => 0, ...$changes];
    }

    public function test_only_root_can_read_or_change_settings(): void
    {
        $this->getJson($this->base)->assertUnauthorized();
        $this->actAs(RoleName::Administrator);
        $this->getJson($this->base)->assertForbidden();
        $this->putJson($this->base, $this->input())->assertForbidden();
        $this->postJson($this->base.'/test')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_credentials_are_encrypted_and_password_never_returned(): void
    {
        $this->actAs();
        $this->putJson($this->base, $this->input())->assertOk()
            ->assertJsonPath('username', 'fixture-seller')->assertJsonPath('hasPassword', true)->assertJsonMissingPath('password');
        $row = DB::table('marketplace_accounts')->first();
        $this->assertStringNotContainsString('fixture-seller', $row->username);
        $this->assertStringNotContainsString('Fixture-Secret', $row->password);
        $this->putJson($this->base, $this->input(['password' => '', 'revision' => 1]))->assertOk()->assertJsonPath('hasPassword', true);
        $this->assertSame('Fixture-Secret', MarketplaceAccount::find('rozetka')->password);
        $this->putJson($this->base, $this->input(['revision' => 1]))->assertConflict();
        $this->putJson($this->base, $this->input(['settings' => ['content_language' => 'en'], 'revision' => 2]))->assertUnprocessable();
    }

    public function test_connection_test_logs_in_and_only_reads_orders(): void
    {
        $this->actAs();
        $this->postJson($this->base.'/test')->assertUnprocessable();
        $this->putJson($this->base, $this->input())->assertOk();
        Http::fake([
            'api-seller.rozetka.com.ua/sites' => Http::response(['success' => true, 'content' => ['access_token' => 'fixture-token']]),
            'api-seller.rozetka.com.ua/orders/search*' => Http::response(['success' => true, 'content' => ['orders' => []]]),
        ]);
        $this->postJson($this->base.'/test')->assertOk()->assertJsonPath('status', 'connected')->assertJsonPath('checks.orders', 'available');
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api-seller.rozetka.com.ua/sites'
            && $request['password'] === base64_encode('Fixture-Secret'));
        Http::assertSent(fn (Request $request) => $request->method() === 'GET' && $request->hasHeader('Authorization', 'Bearer fixture-token'));
        Http::assertSentCount(2);
    }

    public function test_rejected_login_is_reported(): void
    {
        $this->actAs();
        $this->putJson($this->base, $this->input())->assertOk();
        Http::fake(['api-seller.rozetka.com.ua/*' => Http::response(['success' => false, 'errors' => ['message' => 'incorrect_credentials']])]);
        $this->postJson($this->base.'/test')->assertOk()->assertJsonPath('status', 'rejected');
    }
}
