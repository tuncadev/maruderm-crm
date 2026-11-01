<?php

namespace Tests\Feature;

use App\CreateStaffUser;
use App\Models\OrderFiscalLink;
use App\Models\ServiceIntegration;
use App\OrderFiscalisation;
use App\RoleName;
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

    public function test_reports_when_checkbox_is_not_configured(): void
    {
        $this->actAs();
        $this->putJson('/api/v1/orders/fiscal-link', ['source' => 'woocommerce', 'order_id' => '1', 'fiscal_code' => 'FOUND1'])->assertStatus(409)->assertJson(['code' => 'checkbox_not_configured']);
        Http::assertNothingSent();
    }
}
