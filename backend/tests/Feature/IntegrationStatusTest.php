<?php

namespace Tests\Feature;

use App\CreateStaffUser;
use App\Models\StoreIntegration;
use App\RoleName;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IntegrationStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        config(['services.woocommerce.url' => 'https://store.example.test', 'services.woocommerce.key' => 'ck_fixture', 'services.woocommerce.secret' => 'cs_fixture']);
        Http::preventStrayRequests();
    }

    private function signIn(RoleName $role): void
    {
        $user = app(CreateStaffUser::class)->create(['username' => 'sources', 'email' => 'sources@example.test', 'name' => 'Sources'], 'FixturePassword!', $role);
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);
    }

    public function test_administrator_reads_stored_source_status_without_calling_providers(): void
    {
        $checkedAt = now()->startOfSecond();
        StoreIntegration::create(['provider' => 'woocommerce', 'revision' => 1, 'status' => 'rejected', 'checked_at' => $checkedAt]);
        $this->signIn(RoleName::Administrator);

        $this->getJson('/api/v1/orders/sources')->assertOk()->assertJsonCount(11, 'items')
            ->assertJsonPath('items.0', ['key' => 'woocommerce', 'state' => 'error', 'reason' => 'rejected', 'checkedAt' => $checkedAt->toIso8601String()])
            ->assertJsonPath('items.1.state', 'off')
            ->assertJsonPath('items.2.reason', 'not_configured')
            ->assertJsonPath('items.3', ['key' => 'eva', 'state' => 'off', 'reason' => 'not_configured', 'checkedAt' => null])
            ->assertJsonPath('items.4.key', 'kasta')
            ->assertJsonPath('items.5.state', 'off')
            ->assertJsonPath('items.6', ['key' => 'meest', 'state' => 'off', 'reason' => 'not_configured', 'checkedAt' => null])
            ->assertJsonPath('items.9.key', 'vchasno')
            ->assertJsonPath('items.10', ['key' => 'turbosms', 'state' => 'off', 'reason' => 'not_configured', 'checkedAt' => null]);
        Http::assertNothingSent();
    }

    public function test_specialist_roles_cannot_read_source_status(): void
    {
        $this->signIn(RoleName::Manager);

        $this->getJson('/api/v1/orders/sources')->assertForbidden();
    }
}
