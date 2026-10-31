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

class KeyMarketplaceSettingsTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_only_root_can_read_or_change_settings(): void
    {
        $this->getJson('/api/v1/marketplace-integrations/eva')->assertUnauthorized();
        $this->actAs(RoleName::Administrator);
        foreach (['eva', 'kasta'] as $provider) {
            $this->getJson("/api/v1/marketplace-integrations/$provider")->assertForbidden();
            $this->putJson("/api/v1/marketplace-integrations/$provider", ['secret' => 'x', 'revision' => 0])->assertForbidden();
            $this->postJson("/api/v1/marketplace-integrations/$provider/test")->assertForbidden();
        }
        Http::assertNothingSent();
    }

    public function test_eva_credentials_are_encrypted_and_never_returned(): void
    {
        $this->actAs();
        $this->putJson('/api/v1/marketplace-integrations/eva', ['username' => 'fixture-seller', 'secret' => 'Fixture-Secret', 'revision' => 0])->assertOk()
            ->assertJsonPath('username', 'fixture-seller')->assertJsonPath('hasSecret', true)->assertJsonMissingPath('secret');
        $row = DB::table('marketplace_accounts')->where('provider', 'eva')->first();
        $this->assertStringNotContainsString('fixture-seller', $row->username);
        $this->assertStringNotContainsString('Fixture-Secret', $row->password);
        $this->putJson('/api/v1/marketplace-integrations/eva', ['username' => 'fixture-seller', 'secret' => '', 'revision' => 1])->assertOk()->assertJsonPath('hasSecret', true);
        $this->assertSame('Fixture-Secret', MarketplaceAccount::find('eva')->password);
        $this->putJson('/api/v1/marketplace-integrations/eva', ['username' => 'x', 'revision' => 1])->assertConflict();
        $this->putJson('/api/v1/marketplace-integrations/eva', ['remove_credentials' => true, 'revision' => 2])->assertOk()->assertJsonPath('hasSecret', false)->assertJsonPath('username', '');
    }

    public function test_kasta_takes_only_an_api_key(): void
    {
        $this->actAs();
        $this->putJson('/api/v1/marketplace-integrations/kasta', ['username' => 'x', 'secret' => 'k', 'revision' => 0])->assertUnprocessable();
        $this->putJson('/api/v1/marketplace-integrations/kasta', ['secret' => 'fixture-key', 'revision' => 0])->assertOk()
            ->assertJsonPath('usesUsername', false)->assertJsonPath('hasSecret', true);
        $this->assertStringNotContainsString('fixture-key', DB::table('marketplace_accounts')->where('provider', 'kasta')->value('password'));
        $this->getJson('/api/v1/marketplace-integrations/other')->assertNotFound();
    }

    public function test_eva_connection_test_signs_in_and_only_reads_orders(): void
    {
        $this->actAs();
        $this->postJson('/api/v1/marketplace-integrations/eva/test')->assertUnprocessable();
        $this->putJson('/api/v1/marketplace-integrations/eva', ['username' => 'fixture-seller', 'secret' => 'Fixture-Secret', 'revision' => 0])->assertOk();
        Http::fake([
            'merchant-api.eva.ua/api/v1/token' => Http::response(['success' => true, 'data' => ['access' => 'fixture-token', 'refresh' => 'r']]),
            'merchant-api.eva.ua/api/v1/orders*' => Http::response(['success' => true, 'data' => [], 'pagination' => ['count' => 0]]),
        ]);
        $this->postJson('/api/v1/marketplace-integrations/eva/test')->assertOk()->assertJsonPath('status', 'connected')->assertJsonPath('checks.orders', 'available');
        Http::assertSent(fn (Request $request) => $request->url() === 'https://merchant-api.eva.ua/api/v1/token' && $request['password'] === 'Fixture-Secret');
        Http::assertSent(fn (Request $request) => $request->method() === 'GET' && $request->hasHeader('Authorization', 'Bearer fixture-token'));
        Http::assertSentCount(2);
        $this->getJson('/api/v1/orders/sources')->assertOk()->assertJsonPath('items.3', ['key' => 'eva', 'state' => 'online', 'reason' => 'verified', 'checkedAt' => now()->toIso8601String()]);
    }

    public function test_eva_rejected_login_is_reported(): void
    {
        $this->actAs();
        $this->putJson('/api/v1/marketplace-integrations/eva', ['username' => 'fixture-seller', 'secret' => 'wrong', 'revision' => 0])->assertOk();
        Http::fake(['merchant-api.eva.ua/api/v1/token' => Http::response(['detail' => 'No active account'], 401)]);
        $this->postJson('/api/v1/marketplace-integrations/eva/test')->assertOk()->assertJsonPath('status', 'rejected')->assertJsonPath('checks.login', 'rejected');
        Http::assertSentCount(1);
    }

    public function test_kasta_connection_test_reads_products_with_the_key(): void
    {
        $this->actAs();
        $this->putJson('/api/v1/marketplace-integrations/kasta', ['secret' => 'fixture-key', 'revision' => 0])->assertOk();
        Http::fake(['hub.kasta.ua/api/products/list*' => Http::sequence()->push(['items' => []])->push(['error' => 'unauthorized'], 401)]);
        $this->postJson('/api/v1/marketplace-integrations/kasta/test')->assertOk()->assertJsonPath('status', 'connected')->assertJsonPath('checks.products', 'available');
        Http::assertSent(fn (Request $request) => $request->method() === 'GET' && $request->hasHeader('Authorization', 'fixture-key'));
        $this->postJson('/api/v1/marketplace-integrations/kasta/test')->assertOk()->assertJsonPath('status', 'rejected');
    }
}
