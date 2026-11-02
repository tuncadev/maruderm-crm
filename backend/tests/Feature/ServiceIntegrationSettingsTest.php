<?php

namespace Tests\Feature;

use App\CreateStaffUser;
use App\Models\ServiceIntegration;
use App\RoleName;
use App\TurboSmsSettings;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ServiceIntegrationSettingsTest extends TestCase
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
        $user = app(CreateStaffUser::class)->create(['username' => 'services', 'email' => 'services@example.test', 'name' => 'Services'], 'FixturePassword!', $role);
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);
    }

    public function test_only_root_can_read_or_change_settings(): void
    {
        $this->getJson('/api/v1/service-integrations/meest')->assertUnauthorized();
        $this->actAs(RoleName::Administrator);
        foreach (['meest', 'ukrposhta', 'checkbox', 'vchasno', 'turbosms'] as $provider) {
            $this->getJson("/api/v1/service-integrations/$provider")->assertForbidden();
        }
        // PUT and test share one per-user rate limit (5 a minute), so two providers cover the writes.
        foreach (['ukrposhta', 'turbosms'] as $provider) {
            $this->putJson("/api/v1/service-integrations/$provider", ['revision' => 0])->assertForbidden();
            $this->postJson("/api/v1/service-integrations/$provider/test")->assertForbidden();
        }
        Http::assertNothingSent();
    }

    public function test_credentials_are_encrypted_secrets_never_returned_and_kept_when_blank(): void
    {
        $this->actAs();
        $this->getJson('/api/v1/service-integrations/other')->assertNotFound();
        $this->getJson('/api/v1/service-integrations/meest')->assertOk()->assertJsonPath('configured', false)->assertJsonPath('category', 'delivery');
        $this->putJson('/api/v1/service-integrations/meest', ['credentials' => ['username' => 'fixture-login', 'password' => 'Fixture-Secret'], 'revision' => 0])->assertOk()
            ->assertJsonPath('configured', true)->assertJsonPath('fields.0.value', 'fixture-login')
            ->assertJsonPath('fields.1', ['key' => 'password', 'type' => 'secret', 'required' => true, 'value' => '', 'saved' => true]);
        $raw = DB::table('service_integrations')->where('provider', 'meest')->value('credentials');
        $this->assertStringNotContainsString('fixture-login', $raw);
        $this->assertStringNotContainsString('Fixture-Secret', $raw);
        $this->putJson('/api/v1/service-integrations/meest', ['credentials' => ['password' => '', 'contract_id' => 'c-1'], 'revision' => 1])->assertOk();
        $this->assertSame(['username' => 'fixture-login', 'password' => 'Fixture-Secret', 'contract_id' => 'c-1'], ServiceIntegration::find('meest')->credentials);
        $this->putJson('/api/v1/service-integrations/meest', ['credentials' => ['username' => 'x'], 'revision' => 1])->assertConflict();
        $this->putJson('/api/v1/service-integrations/meest', ['credentials' => ['unknown' => 'x'], 'revision' => 2])->assertUnprocessable();
        $this->putJson('/api/v1/service-integrations/meest', ['remove_credentials' => true, 'revision' => 2])->assertOk()->assertJsonPath('configured', false);
        $this->assertNull(DB::table('service_integrations')->where('provider', 'meest')->value('credentials'));
    }

    public function test_meest_test_signs_in_and_reads_a_directory(): void
    {
        $this->actAs();
        $this->postJson('/api/v1/service-integrations/meest/test')->assertUnprocessable();
        $this->putJson('/api/v1/service-integrations/meest', ['credentials' => ['username' => 'login', 'password' => 'secret'], 'revision' => 0])->assertOk();
        Http::fake([
            'api.meest.com/v3.0/openAPI/auth' => Http::response(['status' => 'OK', 'result' => ['token' => 'fixture-token', 'refresh_token' => 'r', 'expiresIn' => 3600]]),
            'api.meest.com/v3.0/openAPI/branchTypes' => Http::response(['status' => 'OK', 'result' => []]),
        ]);
        $this->postJson('/api/v1/service-integrations/meest/test')->assertOk()->assertJsonPath('status', 'connected')->assertJsonPath('checks.directory', 'available');
        Http::assertSent(fn (Request $request) => $request->method() === 'GET' && $request->hasHeader('token', 'fixture-token'));
        Http::assertSentCount(2);
    }

    public function test_turbosms_credentials_are_encrypted_and_blank_token_preserves_saved_secret(): void
    {
        $this->actAs();
        $url = '/api/v1/service-integrations/turbosms';
        $this->getJson($url)->assertOk()->assertJsonPath('category', 'communications')->assertJsonPath('configured', false);
        $this->putJson($url, ['credentials' => ['token' => 'fixture-turbo-token', 'sender' => 'FixtureShop'], 'revision' => 0])
            ->assertOk()->assertJsonPath('configured', true)
            ->assertJsonPath('fields.0', ['key' => 'token', 'type' => 'secret', 'required' => true, 'value' => '', 'saved' => true])
            ->assertDontSee('fixture-turbo-token');
        $raw = DB::table('service_integrations')->where('provider', 'turbosms')->value('credentials');
        $this->assertStringNotContainsString('fixture-turbo-token', $raw);
        $this->assertStringNotContainsString('FixtureShop', $raw);
        $this->putJson($url, ['credentials' => ['token' => '', 'sender' => 'NewShop'], 'revision' => 1])->assertOk();
        $this->assertSame(['token' => 'fixture-turbo-token', 'sender' => 'NewShop'], ServiceIntegration::find('turbosms')->credentials);
        $this->putJson($url, ['remove_credentials' => true, 'revision' => 1])->assertConflict();
        $this->putJson($url, ['remove_credentials' => true, 'revision' => 2])->assertOk()->assertJsonPath('configured', false);
        $this->assertNull(DB::table('service_integrations')->where('provider', 'turbosms')->value('credentials'));
        Http::assertNothingSent();
    }

    public function test_turbosms_test_only_reads_balance_with_header_auth_and_verified_tls(): void
    {
        $this->actAs();
        $url = '/api/v1/service-integrations/turbosms';
        $this->postJson($url.'/test')->assertUnprocessable();
        $this->putJson($url, ['credentials' => ['token' => 'fixture-turbo-token'], 'revision' => 0])->assertOk();
        Http::fake(function (Request $request, array $options) {
            $this->assertSame('GET', $request->method());
            $this->assertSame('https://api.turbosms.ua/user/balance.json', $request->url());
            $this->assertTrue($request->hasHeader('Authorization', 'Bearer fixture-turbo-token'));
            $this->assertTrue($options['verify']);
            $this->assertFalse($options['allow_redirects']);

            return Http::response(['response_code' => 0, 'response_status' => 'OK', 'response_result' => ['balance' => 0]]);
        });
        $this->postJson($url.'/test')->assertOk()->assertJsonPath('status', 'connected')->assertJsonPath('checks.balance', 'available')
            ->assertDontSee('fixture-turbo-token');
        Http::assertSentCount(1);
        $this->getJson('/api/v1/orders/sources')->assertOk()->assertJsonPath('items.10.state', 'online');
        Http::assertSentCount(1);
    }

    public function test_turbosms_classifies_api_error_envelopes_and_refuses_malformed_success(): void
    {
        $settings = app(TurboSmsSettings::class);
        Http::fake(['api.turbosms.ua/*' => Http::sequence()
            ->push(['response_code' => 105, 'response_status' => 'REQUIRED_AUTH'])
            ->push(['response_code' => 106, 'response_status' => 'REQUIRED_ACTIVE_USER'])
            ->push(['response_code' => 999, 'response_status' => 'ERROR'])
            ->push(['response_code' => 0, 'response_result' => null])
            ->push('<html>not JSON</html>')
            ->push([], 302)
            ->push([], 503)]);
        foreach (['rejected', 'rejected', 'unavailable', 'unavailable', 'unavailable', 'unavailable', 'unavailable'] as $expected) {
            $this->assertSame($expected, $settings->test(['token' => 'fixture-turbo-token'])['status']);
        }
        Http::assertSentCount(7);
    }

    public function test_meest_error_envelope_means_rejected(): void
    {
        $this->actAs();
        $this->putJson('/api/v1/service-integrations/meest', ['credentials' => ['username' => 'login', 'password' => 'wrong'], 'revision' => 0])->assertOk();
        Http::fake(['api.meest.com/*' => Http::response(['status' => 'Error', 'info' => ['message' => 'Bad login'], 'result' => null])]);
        $this->postJson('/api/v1/service-integrations/meest/test')->assertOk()->assertJsonPath('status', 'rejected');
        $this->getJson('/api/v1/orders/sources')->assertOk()->assertJsonPath('items.6', fn ($item) => $item['key'] === 'meest' && $item['state'] === 'error');
    }

    public function test_ukrposhta_test_only_reads_with_both_tokens(): void
    {
        $this->actAs();
        $this->putJson('/api/v1/service-integrations/ukrposhta', ['credentials' => ['ecom_bearer' => 'ecom', 'counterparty_token' => 'cp', 'tracking_bearer' => 'track'], 'revision' => 0])->assertOk();
        Http::fake([
            'www.ukrposhta.ua/address-classifier-ws/*' => Http::response(['Entries' => ['Entry' => []]]),
            'www.ukrposhta.ua/ecom/0.0.1/clients/*' => Http::response(['message' => 'not found'], 404),
            'www.ukrposhta.ua/status-tracking/*' => Http::response(['code' => 'UPE02001'], 404),
        ]);
        $this->postJson('/api/v1/service-integrations/ukrposhta/test')->assertOk()->assertJsonPath('status', 'connected')
            ->assertJsonPath('checks', ['ecom' => 'available', 'counterparty' => 'available', 'tracking' => 'available']);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/clients/') && str_contains($request->url(), 'token=cp') && $request->hasHeader('Authorization', 'Bearer ecom'));
        Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET');
    }

    public function test_ukrposhta_fault_rejects_the_bearer(): void
    {
        $this->actAs();
        $this->putJson('/api/v1/service-integrations/ukrposhta', ['credentials' => ['ecom_bearer' => 'bad', 'counterparty_token' => 'cp', 'sandbox' => true], 'revision' => 0])->assertOk()
            ->assertJsonPath('apiUrl', 'https://dev.ukrposhta.ua/ecom/0.0.1');
        Http::fake(['*' => Http::response(['fault' => ['description' => 'Invalid token']])]);
        $this->postJson('/api/v1/service-integrations/ukrposhta/test')->assertOk()->assertJsonPath('status', 'rejected');
        Http::assertSentCount(1);
    }

    public function test_checkbox_test_reads_register_and_cashier_then_signs_out(): void
    {
        $this->actAs();
        $this->putJson('/api/v1/service-integrations/checkbox', ['credentials' => ['license_key' => 'lic', 'login' => 'cashier', 'password' => 'pw'], 'revision' => 0])->assertOk()
            ->assertJsonPath('category', 'fiscal');
        Http::fake([
            'api.checkbox.in.ua/api/v1/cash-registers/info' => Http::response(['id' => 'r', 'fiscal_number' => '4000']),
            'api.checkbox.in.ua/api/v1/cashier/signin' => Http::response(['access_token' => 'jwt']),
            'api.checkbox.in.ua/api/v1/cashier/me' => Http::response(['id' => 'c']),
            'api.checkbox.in.ua/api/v1/cashier/signout' => Http::response(null, 205),
        ]);
        $this->postJson('/api/v1/service-integrations/checkbox/test')->assertOk()->assertJsonPath('status', 'connected');
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/cash-registers/info') && $request->hasHeader('X-License-Key', 'lic'));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/cashier/me') && $request->hasHeader('Authorization', 'Bearer jwt'));
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/shifts') || str_contains($request->url(), '/receipts'));
    }

    public function test_vchasno_test_only_asks_for_the_register_status(): void
    {
        $this->actAs();
        $this->putJson('/api/v1/service-integrations/vchasno', ['credentials' => ['token' => 'prro-token'], 'revision' => 0])->assertOk();
        Http::fake(['kasa.vchasno.ua/api/v3/fiscal/execute' => Http::response(['res' => 0, 'task' => 18, 'info' => ['fisid' => '4000', 'isFis' => 0]])]);
        $this->postJson('/api/v1/service-integrations/vchasno/test')->assertOk()->assertJsonPath('status', 'connected');
        Http::assertSent(fn (Request $request) => $request['fiscal'] === ['task' => 18] && $request->hasHeader('Authorization', 'prro-token'));
        Http::assertSentCount(1);
    }

    public function test_checkbox_prefers_the_cashier_pin(): void
    {
        $this->actAs();
        $this->putJson('/api/v1/service-integrations/checkbox', ['credentials' => ['license_key' => 'lic'], 'revision' => 0])->assertOk()->assertJsonPath('configured', false);
        $this->putJson('/api/v1/service-integrations/checkbox', ['credentials' => ['pin_code' => '1234'], 'revision' => 1])->assertOk()->assertJsonPath('configured', true);
        Http::fake([
            'api.checkbox.in.ua/api/v1/cash-registers/info' => Http::response(['id' => 'r']),
            'api.checkbox.in.ua/api/v1/cashier/signinPinCode' => Http::response(['access_token' => 'jwt']),
            'api.checkbox.in.ua/api/v1/cashier/me' => Http::response(['id' => 'c']),
            'api.checkbox.in.ua/api/v1/cashier/signout' => Http::response(null, 205),
        ]);
        $this->postJson('/api/v1/service-integrations/checkbox/test')->assertOk()->assertJsonPath('status', 'connected');
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/cashier/signinPinCode') && $request['pin_code'] === '1234' && $request->hasHeader('X-License-Key', 'lic'));
        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/cashier/signin'));
    }
}
