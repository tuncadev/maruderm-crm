<?php

namespace Tests\Feature;

use App\CreateStaffUser;
use App\Models\ServiceIntegration;
use App\OrderSmsStatus;
use App\RoleName;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrderSmsStatusTest extends TestCase
{
    use RefreshDatabase;

    private const ID = '11111111-1111-4111-8111-111111111111';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        config(['services.keycrm_sms.username' => 'fixture@example.test', 'services.keycrm_sms.password' => 'fixture-password']);
        Http::preventStrayRequests();
    }

    private function signIn(RoleName $role = RoleName::Administrator): void
    {
        $user = app(CreateStaffUser::class)->create(['username' => 'sms-reader', 'email' => 'reader@example.test', 'name' => 'Reader'], 'FixturePassword!', $role);
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);
    }

    private function url(): string
    {
        return '/api/v1/orders/sms-status?'.http_build_query(['orders' => [['source' => 'woocommerce', 'id' => '6635']]]);
    }

    private function fixtures(bool $messages = true, int $providerStatus = 200): void
    {
        ServiceIntegration::create(['provider' => 'turbosms', 'credentials' => ['token' => 'fixture-turbo-secret'], 'revision' => 1]);
        Http::fake([
            'hzlglobal2026.api.keycrm.app/auth/login' => Http::response(['access_token' => 'fixture-access-token']),
            'hzlglobal2026.api.keycrm.app/orders/statuses*' => Http::response([['id' => 1], ['id' => 12], ['id' => 19]]),
            'hzlglobal2026.api.keycrm.app/orders?*' => Http::response(['data' => [['id' => 43, 'source_id' => 2, 'source_uuid' => '6635', 'client_id' => 7]], 'meta' => ['last_page' => 1]]),
            'hzlglobal2026.api.keycrm.app/auditing/order/43*' => Http::response(['data' => $messages ? [
                ['action' => 'system_action', 'context' => ['message' => 'send_message'], 'created_at' => '2026-11-01T18:13:10Z'],
            ] : [], 'last_page' => 1]),
            'hzlglobal2026.api.keycrm.app/conversations/messages/by_client/7' => Http::response($messages ? [
                ['id' => 261, 'external_id' => self::ID, 'created_at' => '2026-11-01T18:13:11Z', 'channel_driver' => 'turbo_sms', 'type' => 'outgoing', 'message_body' => 'private message text'],
            ] : []),
            'api.turbosms.ua/message/status.json*' => Http::response(['response_code' => 0, 'response_result' => [
                ['message_id' => self::ID, 'response_code' => 0, 'channel' => 'sms', 'status' => 'Delivered'],
            ]], $providerStatus),
        ]);
    }

    public function test_only_root_and_administrator_can_read_sms_status(): void
    {
        $this->getJson($this->url())->assertUnauthorized();
        $this->signIn(RoleName::Manager);
        $this->getJson($this->url())->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_verified_delivery_is_private_read_only_cached_and_contains_no_message_text_or_tokens(): void
    {
        $this->signIn();
        $this->fixtures();
        $this->getJson($this->url())->assertOk()->assertJsonPath('items.0.sms', ['state' => 'delivered', 'count' => 1, 'counts' => ['delivered' => 1]])
            ->assertDontSee('fixture-access-token')->assertDontSee('fixture-turbo-secret')->assertDontSee('private message text')
            ->assertHeader('Cache-Control', 'no-store, private');
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/message/status.json') && $request->hasHeader('Authorization', 'Bearer fixture-turbo-secret'));
        Http::assertNotSent(fn (Request $request): bool => $request->method() !== 'GET' && ! str_ends_with($request->url(), '/auth/login'));
        $count = Http::recorded()->count();
        $this->getJson($this->url())->assertOk()->assertJsonPath('items.0.sms.state', 'delivered');
        Http::assertSentCount($count);
    }

    public function test_complete_empty_history_means_no_record_not_not_sent(): void
    {
        $this->signIn();
        $this->fixtures(false);
        $this->getJson($this->url())->assertOk()->assertJsonPath('items.0.sms.state', 'no_record');
    }

    public function test_failed_provider_lookup_is_unknown_not_no_record(): void
    {
        $this->signIn();
        $this->fixtures(true, 503);
        $this->getJson($this->url())->assertOk()->assertJsonPath('items.0.sms.state', 'unknown');
    }

    public function test_missing_configuration_performs_no_external_requests(): void
    {
        $this->signIn(RoleName::Root);
        $this->getJson($this->url())->assertOk()->assertJsonPath('items.0.sms.state', 'not_connected');
        Http::assertNothingSent();
    }

    public function test_message_is_not_assigned_to_two_orders_or_two_send_actions(): void
    {
        $message = ['external_id' => self::ID, 'created_at' => '2026-11-01T18:13:11Z'];
        $this->assertNull(OrderSmsStatus::correlate(43, [$message], [43 => ['2026-11-01T18:13:10Z'], 44 => ['2026-11-01T18:13:12Z']]));
        $this->assertNull(OrderSmsStatus::correlate(43, [$message], [43 => ['2026-11-01T18:13:10Z', '2026-11-01T18:13:12Z']]));
        $this->assertSame([], OrderSmsStatus::correlate(43, [$message], [43 => ['2026-10-01T18:13:10Z'], 44 => ['2026-11-01T18:13:10Z']]));
        $this->assertNull(OrderSmsStatus::correlate(43, [['created_at' => null]], []));
    }

    public function test_an_unmatched_order_stays_unknown_and_does_not_borrow_customer_messages(): void
    {
        $this->signIn();
        $this->fixtures();
        $url = '/api/v1/orders/sms-status?'.http_build_query(['orders' => [['source' => 'prom', 'id' => '6635']]]);
        $this->getJson($url)->assertOk()->assertJsonPath('items.0.sms.state', 'unknown');
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/conversations/'));
    }
}
