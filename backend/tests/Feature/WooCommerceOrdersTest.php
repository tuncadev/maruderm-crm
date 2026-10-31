<?php

namespace Tests\Feature;

use App\CreateStaffUser;
use App\Models\User;
use App\OrderStatuses;
use App\RoleName;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WooCommerceOrdersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        config(['services.woocommerce.url' => 'https://store.example.test', 'services.woocommerce.key' => 'ck_fixture', 'services.woocommerce.secret' => 'cs_fixture']);
        Http::preventStrayRequests();
    }

    private function reader(RoleName $role = RoleName::Administrator): User
    {
        $user = app(CreateStaffUser::class)->create(['username' => 'reader', 'email' => 'reader@example.test', 'name' => 'Reader'], 'FixturePassword!', $role);
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);

        return $user;
    }

    private function order(): array
    {
        return [
            'id' => 42, 'number' => 'WEB-42', 'status' => 'processing', 'currency' => 'EUR', 'total' => '34.50',
            'date_created_gmt' => '2026-10-28T10:00:00', 'date_paid_gmt' => null,
            'billing' => ['first_name' => 'Example', 'last_name' => 'Buyer', 'city' => 'Kyiv', 'email' => 'example@example.test', 'phone' => '+380000000000', 'private_field' => 'hidden'],
            'shipping' => ['city' => 'Kyiv', 'address_1' => 'Example street', 'meta_data' => ['private']],
            'payment_method_title' => 'Card', 'shipping_total' => '4.50', 'total_tax' => '5.00', 'discount_total' => '2.00',
            'shipping_lines' => [['method_title' => 'Carrier', 'meta_data' => ['private']]],
            'line_items' => [['id' => 7, 'name' => '<script>example</script>', 'sku' => 'ABC', 'quantity' => 2, 'subtotal' => '32.00', 'total' => '30.00', 'total_tax' => '5.00', 'meta_data' => ['secret']]],
            'order_key' => 'private-order-key', 'customer_ip_address' => 'private-ip', 'payment_url' => 'private-payment-link',
            'meta_data' => [['value' => 'private-metadata']],
        ];
    }

    public function test_table_combines_statuses_and_sorts_before_pagination_across_store_pages(): void
    {
        $this->reader();
        $first = [...$this->order(), 'id' => 41, 'number' => '41', 'total' => '90.00'];
        $second = [...$this->order(), 'id' => 43, 'number' => '43', 'status' => 'keycrm-20', 'total' => '12.00'];
        $excluded = [...$this->order(), 'id' => 44, 'status' => 'cancelled'];
        Http::fakeSequence()->push([$first], 200, ['X-WP-TotalPages' => 2])
            ->push([$second, $excluded], 200, ['X-WP-TotalPages' => 2]);
        $this->getJson('/api/v1/orders?table=1&statuses[]=processing&statuses[]=keycrm-20&sort=total&direction=asc')
            ->assertOk()->assertJsonPath('total', 2)->assertJsonPath('orders.0.id', 43)->assertJsonPath('orders.1.id', 41);
        Http::assertSentCount(2);
    }

    public function test_table_exposes_only_safe_commerce_fields_and_explicit_channel(): void
    {
        $this->reader();
        $order = [...$this->order(), 'status' => 'completed', 'meta_data' => [
            ['key' => '_order_source', 'value' => 'rozetka'],
            ['key' => 'private_token', 'value' => 'private-metadata'],
        ]];
        Http::fake(['store.example.test/*' => Http::response([$order])]);
        $this->getJson('/api/v1/orders?table=1')->assertOk()
            ->assertJsonPath('orders.0.paymentMethod', 'Card')->assertJsonPath('orders.0.shippingMethods.0', 'Carrier')
            ->assertJsonPath('orders.0.paymentStatus', 'unrecorded')->assertJsonPath('orders.0.source', 'rozetka')
            ->assertJsonPath('orders.0.products.0.quantity', 2)->assertJsonPath('orders.0.products.0.sku', 'ABC')
            ->assertJsonMissingPath('orders.0.billing')->assertJsonMissingPath('orders.0.meta_data')
            ->assertDontSee('private-metadata')->assertDontSee('private-order-key')->assertDontSee('private-ip');
    }

    public function test_table_column_filters_and_page_boundaries_apply_to_the_complete_collection(): void
    {
        $this->reader();
        $rows = array_map(fn ($id) => [...$this->order(), 'id' => $id, 'number' => (string) $id], range(1, 23));
        $rows[] = [...$this->order(), 'id' => 24, 'payment_method_title' => 'Cash'];
        Http::fake(['store.example.test/*' => Http::response($rows)]);
        $this->getJson('/api/v1/orders?table=1&per_page=10&page=3&sort=number&direction=asc&columns[paymentMethod]=card')
            ->assertOk()->assertJsonPath('total', 23)->assertJsonPath('lastPage', 3)->assertJsonCount(3, 'orders')
            ->assertJsonPath('orders.0.number', '21');
    }

    public function test_table_does_not_treat_fulfillment_or_referrer_as_payment_or_marketplace(): void
    {
        $this->reader();
        $rows = [
            [...$this->order(), 'status' => 'completed', 'meta_data' => [['key' => '_wc_order_attribution_utm_source', 'value' => 'rozetka']]],
            [...$this->order(), 'status' => 'keycrm-20'],
            [...$this->order(), 'status' => 'refunded', 'date_paid_gmt' => '2026-10-28T11:00:00'],
        ];
        Http::fake(['store.example.test/*' => Http::response($rows)]);
        $this->getJson('/api/v1/orders?table=1')->assertOk()
            ->assertJsonPath('orders.0.source', 'woocommerce')->assertJsonPath('orders.0.paymentStatus', 'unrecorded')
            ->assertJsonPath('orders.2.paymentStatus', 'refunded');
        $this->getJson('/api/v1/orders?table=1&columns[paymentStatus]=paid')
            ->assertOk()->assertJsonCount(1, 'orders')->assertJsonPath('orders.0.status', 'keycrm-20');
    }

    public function test_table_fails_instead_of_returning_partial_results_at_collection_limit(): void
    {
        $this->reader();
        Http::fake(['store.example.test/*' => Http::response([$this->order()], 200, ['X-WP-TotalPages' => 21])]);
        $this->getJson('/api/v1/orders?table=1')->assertStatus(503)
            ->assertJsonPath('code', 'orders_unavailable')->assertJsonMissingPath('orders');
        Http::assertSentCount(20);
    }

    public function test_table_rejects_unknown_columns_and_invalid_sorting_before_store_access(): void
    {
        $this->reader();
        $this->getJson('/api/v1/orders?table=1&sort=meta_data')->assertUnprocessable();
        $this->getJson('/api/v1/orders?table=1&columns[order_key]=secret')->assertUnprocessable();
        $this->getJson('/api/v1/orders?table=1&statuses[]=bad%20status')->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_guests_cannot_read_orders_or_trigger_store_requests(): void
    {
        $this->getJson('/api/v1/orders')->assertUnauthorized()->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('/api/v1/orders/42')->assertUnauthorized();
        $this->get('/api/v1/orders')->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');
        Http::assertNothingSent();
    }

    public function test_administrator_gets_paginated_allowlisted_data_with_server_side_header_authentication(): void
    {
        $this->reader();
        Http::fake(['store.example.test/*' => Http::response([$this->order()], 200, ['X-WP-Total' => 41, 'X-WP-TotalPages' => 3])]);
        $this->getJson('/api/v1/orders?page=2&search=buyer&status=processing')->assertOk()
            ->assertJsonPath('page', 2)->assertJsonPath('total', 41)->assertJsonPath('lastPage', 3)
            ->assertJsonPath('orders.0.currency', 'EUR')->assertJsonPath('orders.0.customer', 'Example Buyer')
            ->assertJsonPath('orders.0.itemCount', 2)->assertJsonPath('orders.0.createdAt', '2026-10-28T10:00:00Z')
            ->assertJsonMissingPath('orders.0.billing')->assertJsonMissingPath('orders.0.meta_data')
            ->assertJsonMissingPath('orders.0.order_key')->assertHeader('Cache-Control', 'no-store, private');
        Http::assertSent(fn ($request) => $request->method() === 'GET'
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('ck_fixture:cs_fixture'))
            && ! str_contains($request->url(), 'ck_fixture') && ! str_contains($request->url(), 'cs_fixture')
            && $request['page'] == 2 && $request['search'] === 'buyer' && $request['status'] === 'processing');
    }

    public function test_root_can_read_real_detail_fields_but_not_private_metadata(): void
    {
        $this->reader(RoleName::Root);
        Http::fake(['store.example.test/*' => Http::response($this->order())]);
        $this->getJson('/api/v1/orders/42')->assertOk()->assertJsonPath('billing.email', 'example@example.test')
            ->assertJsonPath('shipping.address_1', 'Example street')->assertJsonPath('lines.0.quantity', 2)
            ->assertJsonPath('shippingMethods.0', 'Carrier')->assertJsonPath('paidAt', null)
            ->assertJsonMissingPath('billing.private_field')->assertJsonMissingPath('shipping.meta_data')
            ->assertJsonMissingPath('lines.0.meta_data')->assertJsonMissingPath('order_key')->assertJsonMissingPath('payment_url');
    }

    public function test_manager_operational_permission_does_not_implicitly_grant_this_initial_integration(): void
    {
        $this->reader(RoleName::Manager);
        $this->getJson('/api/v1/orders')->assertForbidden();
        $this->getJson('/api/v1/orders/42')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_viewer_cannot_read_orders(): void
    {
        $this->reader(RoleName::Viewer);
        $this->getJson('/api/v1/orders')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_revoked_session_cannot_read_orders(): void
    {
        $user = $this->reader();
        $user->forceFill(['auth_version' => $user->auth_version + 1])->save();
        $this->getJson('/api/v1/orders')->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_invalid_filters_fail_before_any_upstream_request(): void
    {
        $this->reader();
        $this->getJson('/api/v1/orders?page=0')->assertUnprocessable();
        $this->getJson('/api/v1/orders?status=..%2Fprivate')->assertUnprocessable();
        $this->getJson('/api/v1/orders?search='.str_repeat('x', 101))->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_missing_configuration_is_safe_and_sends_no_request(): void
    {
        $this->reader();
        config(['services.woocommerce.secret' => '']);
        $this->getJson('/api/v1/orders')->assertStatus(503)->assertExactJson(['code' => 'orders_unavailable']);
        Http::assertNothingSent();
    }

    public function test_upstream_errors_and_redirects_never_expose_private_details(): void
    {
        $this->reader();
        Http::fake(['*' => Http::sequence()->push('private server detail cs_fixture', 500)->push('', 302, ['Location' => 'https://other.example.test'])]);
        foreach ([1, 2] as $attempt) {
            $this->getJson('/api/v1/orders')->assertStatus(503)->assertExactJson(['code' => 'orders_unavailable']);
        }
        Http::assertSentCount(2);
    }

    public function test_missing_order_and_malformed_collection_are_handled_honestly(): void
    {
        $this->reader();
        Http::fake(['*' => Http::sequence()->push(['code' => 'missing'], 404)->push(['unexpected' => 'object'])]);
        $this->getJson('/api/v1/orders/42')->assertNotFound()->assertExactJson(['code' => 'order_not_found']);
        $this->getJson('/api/v1/orders')->assertStatus(503)->assertExactJson(['code' => 'orders_unavailable']);
    }

    public function test_page_sizes_and_keycrm_status_mapping(): void
    {
        $this->reader();
        $order = $this->order();
        $order['status'] = 'keycrm-19';
        Http::fake(['*' => Http::response([$order], 200, ['X-WP-Total' => 13, 'X-WP-TotalPages' => 2])]);
        $this->getJson('/api/v1/orders')->assertOk()->assertJsonPath('perPage', 10)
            ->assertJsonPath('orders.0.status', 'keycrm-19')->assertJsonPath('orders.0.statusKey', 'cancelled')
            ->assertJsonPath('orders.0.statusTone', 'cancelled');
        foreach ([10, 20, 50, 100] as $size) {
            $this->getJson('/api/v1/orders?per_page='.$size.'&status=keycrm-19')->assertOk()->assertJsonPath('perPage', $size);
        }
        $this->getJson('/api/v1/orders?per_page=30')->assertUnprocessable();
        Http::assertSent(fn ($request) => $request['per_page'] == 100 && $request['status'] === 'keycrm-19');
    }

    public function test_recent_orders_can_use_the_same_inclusive_overview_boundaries(): void
    {
        $this->reader();
        Http::fake(['*' => Http::response([])]);
        $this->getJson('/api/v1/orders?after=2026-10-24T00:00:00%2B03:00&before=2026-10-26T23:59:59%2B02:00')->assertOk();
        Http::assertSent(fn ($request) => $request['after'] === '2026-10-24T00:00:00+03:00'
            && $request['before'] === '2026-10-26T23:59:59+02:00');
        $this->getJson('/api/v1/orders?after=invalid&before=also-invalid')->assertUnprocessable();
        $this->getJson('/api/v1/orders?after=2026-10-24')->assertUnprocessable();
    }

    public function test_completed_paid_and_unknown_statuses_remain_distinct(): void
    {
        foreach (['keycrm-12' => ['completed', 'success'], 'keycrm-20' => ['paid', 'paid'], 'future-stage' => ['future-stage', 'neutral']] as $slug => [$key, $tone]) {
            $status = OrderStatuses::describe($slug);
            $this->assertSame($key, $status['key']);
            $this->assertSame($tone, $status['tone']);
        }
    }

    public function test_no_order_mutation_endpoint_is_exposed(): void
    {
        $this->reader();
        $this->postJson('/api/v1/orders', [])->assertMethodNotAllowed();
        $this->putJson('/api/v1/orders/42', [])->assertMethodNotAllowed();
        $this->deleteJson('/api/v1/orders/42')->assertMethodNotAllowed();
        Http::assertNothingSent();
    }

    public function test_completed_cash_on_delivery_and_bank_transfer_count_as_paid_without_a_payment_date(): void
    {
        $this->reader();
        Http::fake(['store.example.test/*' => Http::response([
            [...$this->order(), 'id' => 1, 'number' => '1', 'status' => 'completed', 'payment_method' => 'cod'],
            [...$this->order(), 'id' => 2, 'number' => '2', 'status' => 'completed', 'payment_method' => 'bacs'],
            [...$this->order(), 'id' => 3, 'number' => '3', 'status' => 'processing', 'payment_method' => 'cod'],
            [...$this->order(), 'id' => 4, 'number' => '4', 'status' => 'completed', 'payment_method' => 'stripe'],
        ])]);
        $this->getJson('/api/v1/orders?table=1&sort=number&direction=asc')->assertOk()
            ->assertJsonPath('orders.0.paymentStatus', 'paid')->assertJsonPath('orders.1.paymentStatus', 'paid')
            ->assertJsonPath('orders.2.paymentStatus', 'unrecorded')->assertJsonPath('orders.3.paymentStatus', 'unrecorded');
    }
}
