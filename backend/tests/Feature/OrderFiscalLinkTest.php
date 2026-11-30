<?php

namespace Tests\Feature;

use App\CheckboxReceipts;
use App\CreateStaffUser;
use App\Models\OrderFiscalLink;
use App\Models\ServiceIntegration;
use App\OrderFiscalisation;
use App\OrderSources;
use App\RoleName;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrderFiscalLinkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Http::preventStrayRequests();
    }

    private function actAs(RoleName $role = RoleName::Administrator): void
    {
        $user = app(CreateStaffUser::class)->create(['username' => 'fiscal', 'email' => 'fiscal@example.test', 'name' => 'Fiscal'], 'FixturePassword!', $role);
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);
    }

    private function checkbox(): void
    {
        ServiceIntegration::query()->create(['provider' => 'checkbox', 'credentials' => ['license_key' => 'LICENSE', 'pin_code' => '1234'], 'revision' => 1]);
        Http::fake([
            '*/cashier/signinPinCode' => Http::response(['access_token' => 'TOKEN']),
            '*/receipts?*' => fn (Request $request) => str_contains($request->url(), 'fiscal_code=FOUND1')
                ? Http::response(['results' => [['type' => 'SELL', 'fiscal_code' => 'FOUND1', 'total_sum' => 61500, 'fiscal_date' => '2026-10-20T10:00:00+03:00']]])
                : Http::response(['results' => []]),
        ]);
    }

    public function test_links_a_receipt_that_checkbox_confirms_and_marks_the_order_issued(): void
    {
        $this->checkbox();
        $this->actAs();
        $this->putJson('/api/v1/orders/fiscal-link', ['source' => 'woocommerce', 'order_id' => '6611', 'fiscal_code' => 'FOUND1'])
            ->assertOk()->assertJson(['fiscal' => 'issued', 'fiscalCode' => 'FOUND1', 'fiscalDate' => '2026-10-20T10:00:00+03:00', 'fiscalManual' => true]);
        $this->assertDatabaseHas('order_fiscal_links', ['order_key' => 'woocommerce:6611', 'fiscal_code' => 'FOUND1', 'receipt_total' => '615.00']);

        Http::fake(['*/receipts/search*' => Http::response(['results' => []])]);
        $rows = app(OrderFiscalisation::class)->annotate([['source' => 'woocommerce', 'id' => 6611, 'number' => '6611', 'total' => '615.00', 'createdAt' => now()->subDay()->toIso8601String(), 'currency' => 'UAH']]);
        $this->assertSame(['issued', 'FOUND1', true], [$rows[0]['fiscal'], $rows[0]['fiscalCode'], $rows[0]['fiscalManual']]);
        $this->assertNotNull($rows[0]['fiscalDate']);

        $this->deleteJson('/api/v1/orders/fiscal-link', ['source' => 'woocommerce', 'order_id' => '6611'])->assertOk();
        $this->assertDatabaseCount('order_fiscal_links', 0);
    }

    public function test_rejects_unknown_or_already_linked_receipts_and_bad_input(): void
    {
        $this->checkbox();
        $this->actAs();
        $this->putJson('/api/v1/orders/fiscal-link', ['source' => 'woocommerce', 'order_id' => '1', 'fiscal_code' => 'MISSING'])->assertStatus(422)->assertJson(['code' => 'receipt_not_found']);
        OrderFiscalLink::query()->create(['order_key' => 'woocommerce:2', 'fiscal_code' => 'FOUND1']);
        $this->putJson('/api/v1/orders/fiscal-link', ['source' => 'woocommerce', 'order_id' => '1', 'fiscal_code' => 'FOUND1'])->assertStatus(422)->assertJson(['code' => 'receipt_already_linked']);
        $this->putJson('/api/v1/orders/fiscal-link', ['source' => 'shop', 'order_id' => '1', 'fiscal_code' => 'FOUND1'])->assertStatus(422);
        $this->putJson('/api/v1/orders/fiscal-link', ['source' => 'prom', 'order_id' => '1', 'fiscal_code' => 'FOUND1'])->assertStatus(422);
        $this->putJson('/api/v1/orders/fiscal-link', ['source' => 'woocommerce', 'order_id' => '1', 'fiscal_code' => 'bad code!'])->assertStatus(422);
    }

    public function test_requires_checkbox_and_an_order_reader(): void
    {
        $this->putJson('/api/v1/orders/fiscal-link', ['source' => 'woocommerce', 'order_id' => '1', 'fiscal_code' => 'FOUND1'])->assertUnauthorized();
        $this->actAs(RoleName::Accountant);
        $this->putJson('/api/v1/orders/fiscal-link', ['source' => 'woocommerce', 'order_id' => '1', 'fiscal_code' => 'FOUND1'])->assertForbidden();
    }

    private function listingSource(array $rows): void
    {
        $source = $this->mock(OrderSources::class);
        $source->shouldReceive('tableRows')->once()->with('')->andReturn([$rows, []]);
        $source->shouldReceive('metadata')->once()->andReturn([]);
    }

    public function test_order_receipt_lookup_splits_the_provider_window_and_deduplicates_its_boundary(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-30T08:00:00Z'));
        $this->checkbox();
        $this->actAs();
        $this->listingSource([
            ['source' => 'woocommerce', 'id' => '1001', 'number' => '1001', 'createdAt' => '2026-08-31T12:00:00Z', 'total' => '100.00', 'currency' => 'UAH'],
            ['source' => 'woocommerce', 'id' => '1002', 'number' => '1002', 'createdAt' => '2026-11-28T11:00:00Z', 'total' => '100.00', 'currency' => 'UAH'],
        ]);
        $windows = [];
        Http::fake(['*/receipts/search*' => function (Request $request) use (&$windows) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $from = CarbonImmutable::parse($query['from_date']);
            $to = CarbonImmutable::parse($query['to_date']);
            $windows[] = [$from->toIso8601String(), $to->toIso8601String()];
            if ($to->greaterThan($from->addDays(90))) {
                return Http::response(['code' => 'date.wrong_interval'], 400);
            }

            return Http::response(['results' => [
                ['type' => 'SELL', 'fiscal_code' => 'BOUNDARY1', 'total_sum' => 10000, 'fiscal_date' => '2026-11-27T12:00:00Z', 'order_id' => '1002'],
            ]]);
        }]);
        $this->getJson('/api/v1/orders?table=1')->assertOk()
            ->assertJsonPath('fiscalisation', true)->assertJsonPath('fiscalComplete', true)
            ->assertJsonPath('orders.0.fiscalCode', 'BOUNDARY1')->assertJsonPath('orders.1.fiscal', 'none');
        $this->assertCount(1, app(CheckboxReceipts::class)->between(
            CarbonImmutable::parse('2026-08-30T12:00:00Z'), CarbonImmutable::parse('2026-11-30T09:00:00Z'),
        ));
        $this->assertSame([
            ['2026-08-30T12:00:00+00:00', '2026-11-27T12:00:00+00:00'],
            ['2026-11-27T12:00:00+00:00', '2026-11-30T09:00:00+00:00'],
        ], $windows);
    }

    public function test_receipt_outage_keeps_the_column_present_and_status_unknown(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-30T08:00:00Z'));
        $this->checkbox();
        $this->actAs();
        $this->listingSource([
            ['source' => 'woocommerce', 'id' => '1001', 'number' => '1001', 'createdAt' => '2026-08-31T12:00:00Z', 'total' => '100.00', 'currency' => 'UAH'],
        ]);
        Http::fake(['*/receipts/search*' => function (Request $request) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return CarbonImmutable::parse($query['from_date'])->month === 8
                ? Http::response(['results' => []])
                : Http::response([], 503);
        }]);

        $this->getJson('/api/v1/orders?table=1')->assertOk()
            ->assertJsonPath('fiscalisation', true)->assertJsonPath('fiscalComplete', false)
            ->assertJsonPath('orders.0.fiscal', null)->assertJsonPath('orders.0.fiscalConfidence', 'unknown');
    }

    public function test_reports_when_checkbox_is_not_configured(): void
    {
        $this->actAs();
        $this->putJson('/api/v1/orders/fiscal-link', ['source' => 'woocommerce', 'order_id' => '1', 'fiscal_code' => 'FOUND1'])->assertStatus(409)->assertJson(['code' => 'checkbox_not_configured']);
        Http::assertNothingSent();
    }
}
