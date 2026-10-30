<?php

namespace Tests\Feature;

use App\CreateStaffUser;
use App\Models\ShippingIntegration;
use App\NovaPoshtaSettings;
use App\RoleName;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NovaPoshtaSettingsTest extends TestCase
{
    use RefreshDatabase;

    private string $base = '/api/v1/shipping-integrations/nova-poshta';

    private string $key = '0123456789abcdef0123456789abcdef';

    private string $sender = 'e74a2039-3a4d-11f1-a1d5-48df37b921da';

    private string $contact = '01b658a5-3a4e-11f1-a1d5-48df37b921da';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Http::preventStrayRequests();
    }

    private function actAs(RoleName $role = RoleName::Root): void
    {
        $user = app(CreateStaffUser::class)->create(['username' => 'carrier', 'email' => 'carrier@example.test', 'name' => 'Carrier'], 'FixturePassword!', $role);
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);
    }

    private function input(array $sender = [], array $changes = []): array
    {
        $settings = NovaPoshtaSettings::defaults();
        $settings['sender'] = [...$settings['sender'], ...$sender];

        return ['api_key' => $this->key, 'settings' => $settings, 'revision' => 0, ...$changes];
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

    public function test_key_and_sender_details_are_encrypted_and_never_returned(): void
    {
        $this->actAs();
        $this->putJson($this->base, $this->input(['phone' => '380000000000', 'contact_name' => 'Fixture Person']))->assertOk()
            ->assertJsonPath('hasKey', true)->assertJsonPath('keyPreview', '0123••••••••cdef')
            ->assertJsonPath('settings.sender.phone', '380000000000')->assertJsonMissingPath('api_key');
        $row = DB::table('shipping_integrations')->first();
        $this->assertStringNotContainsString($this->key, $row->api_key);
        $this->assertStringNotContainsString('380000000000', $row->settings);
        $this->assertSame($this->key, ShippingIntegration::find('nova_poshta')->api_key);
    }

    public function test_invalid_values_and_stale_revisions_are_rejected(): void
    {
        $this->actAs();
        $this->putJson($this->base, $this->input([], ['api_key' => 'not-a-key']))->assertUnprocessable();
        $this->putJson($this->base, $this->input(['counterparty_ref' => 'abc']))->assertUnprocessable();
        $this->putJson($this->base, $this->input(['phone' => '0630000000']))->assertUnprocessable();
        $this->putJson($this->base, $this->input())->assertOk();
        $this->putJson($this->base, $this->input())->assertConflict();
    }

    public function test_connection_test_only_calls_read_methods_and_checks_saved_refs(): void
    {
        $this->actAs();
        $this->putJson($this->base, $this->input(['counterparty_ref' => $this->sender, 'contact_ref' => $this->contact]))->assertOk();
        Http::fake(['api.novaposhta.ua/*' => function (Request $request) {
            return Http::response(['success' => true, 'errors' => [], 'data' => [['Ref' => $request['calledMethod'] === 'getCounterparties' ? $this->sender : $this->contact, 'Description' => 'Fixture']]]);
        }]);
        $this->postJson($this->base.'/test')->assertOk()->assertJsonPath('status', 'partial')
            ->assertJsonPath('checks.api_key', 'available')->assertJsonPath('checks.sender', 'available')
            ->assertJsonPath('checks.contact', 'available')->assertJsonPath('checks.warehouse', 'not_set');
        Http::assertSent(fn (Request $request): bool => in_array($request['calledMethod'], ['getCounterparties', 'getCounterpartyContactPersons', 'getCities', 'getWarehouses'], true)
            && $request['apiKey'] === $this->key && $request->url() === NovaPoshtaSettings::ENDPOINT);
    }

    public function test_rejected_key_is_reported(): void
    {
        $this->actAs();
        $this->putJson($this->base, $this->input())->assertOk();
        Http::fake(['api.novaposhta.ua/*' => Http::response(['success' => false, 'errors' => ['API key expired'], 'data' => []])]);
        $this->postJson($this->base.'/test')->assertOk()->assertJsonPath('status', 'rejected')->assertJsonPath('checks.api_key', 'rejected');
    }

    public function test_lookups_need_a_saved_key(): void
    {
        $this->actAs();
        $this->getJson($this->base.'/senders')->assertUnprocessable();
        Http::assertNothingSent();
    }
}
