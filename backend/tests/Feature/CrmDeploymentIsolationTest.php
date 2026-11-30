<?php

namespace Tests\Feature;

use App\KeyCrmSmsHistory;
use App\Models\CommerceWebhookEvent;
use App\OrderMirror;
use App\OrderSmsStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CrmDeploymentIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_same_external_order_id_and_signed_payload_are_scoped_to_fixed_installation(): void
    {
        Bus::fake();
        $mirror = app(OrderMirror::class);
        $this->selectFixtureInstallation('second-store', 'a');
        $secondScope = $mirror->scope();
        $mirror->store($this->order('A-7'), $secondScope);
        $this->webhook('a', 'second-store')->assertAccepted();

        $this->selectFixtureInstallation('third-store', 'b');
        $thirdScope = $mirror->scope();
        $this->assertNotSame($secondScope, $thirdScope);
        $this->assertSame([], $mirror->rows());
        // Keep the source URL correct: this verifies the other installation's key is rejected independently.
        $this->webhook('a', 'third-store')->assertUnauthorized();
        $this->assertDatabaseCount('commerce_webhook_events', 1);
        $mirror->store($this->order('B-7'), $thirdScope);
        $this->webhook('b', 'third-store')->assertAccepted();

        $this->assertSame(['B-7'], array_column($mirror->rows(), 'number'));
        $this->assertDatabaseCount('commerce_orders', 2);
        $this->assertSame(1, CommerceWebhookEvent::where('scope', $thirdScope)->count());
        $this->selectFixtureInstallation('second-store', 'a');
        $this->assertSame($secondScope, $mirror->scope());
        $this->assertSame(['A-7'], array_column($mirror->rows(), 'number'));
        $this->assertSame(1, CommerceWebhookEvent::where('scope', $secondScope)->count());
        Http::assertNothingSent();
    }

    public function test_standalone_uses_optional_own_brand_and_never_calls_pilot_adapters(): void
    {
        $this->selectFixtureInstallation('second-store', 'a');
        config(['services.keycrm_sms.username' => 'pilot-fixture', 'services.keycrm_sms.password' => 'pilot-fixture',
            'services.wordpress.branding_url' => 'https://pilot.example.test/branding',
            'crm-deployment.standalone_brand_name' => 'Second Store', 'crm-deployment.standalone_brand_logo' => 'https://second-store.example.test/logo.png']);

        $this->getJson('/api/v1/branding?tenant_id=maruderm')->assertOk()->assertExactJson([
            'name' => 'Second Store', 'logoUrl' => 'https://second-store.example.test/logo.png',
        ]);
        $this->assertFalse(app(KeyCrmSmsHistory::class)->configured());
        $references = [['source' => 'woocommerce', 'id' => '7']];
        $this->assertSame('not_connected', app(OrderSmsStatus::class)->inspect($references)[0]['sms']['state']);
        config(['crm-deployment.standalone_brand_name' => '']);
        $this->getJson('/api/v1/branding')->assertServiceUnavailable()->assertExactJson(['code' => 'branding_unavailable']);
        Http::assertNothingSent();
    }

    private function selectFixtureInstallation(string $instance, string $fixture): void
    {
        config([
            'crm-deployment.profile' => 'standalone', 'app.crm_instance' => $instance,
            'order-sync.enabled' => true, 'order-sync.webhook_secret' => str_repeat($fixture, 40),
            'services.woocommerce.url' => 'https://'.$instance.'.example.test',
            'services.woocommerce.key' => 'ck_fixture_'.$fixture, 'services.woocommerce.secret' => 'cs_fixture_'.$fixture,
        ]);
    }

    /** @return array<string, mixed> */
    private function order(string $number): array
    {
        return ['id' => 7, 'number' => $number, 'date_created_gmt' => '2026-10-01T10:00:00',
            'date_modified_gmt' => '2026-11-06T11:00:00', 'status' => 'processing',
            'currency' => 'UAH', 'total' => '100.00', 'line_items' => []];
    }

    private function webhook(string $fixture, string $source): TestResponse
    {
        $body = '{"id":7}';
        $signature = base64_encode(hash_hmac('sha256', $body, str_repeat($fixture, 40), true));

        return $this->call('POST', '/api/v1/webhooks/woocommerce/orders', [], [], [], ['CONTENT_TYPE' => 'application/json',
            'HTTP_X_WC_WEBHOOK_TOPIC' => 'order.updated', 'HTTP_X_WC_WEBHOOK_SOURCE' => 'https://'.$source.'.example.test/',
            'HTTP_X_WC_WEBHOOK_SIGNATURE' => $signature], $body);
    }
}
