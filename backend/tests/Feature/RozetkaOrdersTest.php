<?php

namespace Tests\Feature;

use App\CreateStaffUser;
use App\Models\MarketplaceAccount;
use App\RoleName;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RozetkaOrdersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        config(['services.woocommerce.url' => 'https://store.example.test', 'services.woocommerce.key' => 'ck_fixture', 'services.woocommerce.secret' => 'cs_fixture']);
        MarketplaceAccount::create(['provider' => 'rozetka', 'username' => 'fixture-seller', 'password' => 'Fixture-Secret', 'settings' => ['content_language' => 'uk'], 'revision' => 1, 'status' => 'connected']);
        Http::preventStrayRequests();
    }

    private function reader(): void
    {
        $user = app(CreateStaffUser::class)->create(['username' => 'reader', 'email' => 'reader@example.test', 'name' => 'Reader'], 'FixturePassword!', RoleName::Administrator);
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);
    }

    private function order(array $overrides = []): array
    {
        return [
            'id' => 909923847, 'created' => now('Europe/Kyiv')->subDay()->format('Y-m-d H:i:s'), 'status' => 6, 'status_group' => 2,
            'amount' => '1250.00', 'amount_with_discount' => '1200.00', 'ttn' => 'RZD-123456789',
            'user_title' => ['first_name' => 'Example', 'last_name' => 'Buyer', 'full_name' => 'Buyer Example'], 'user_phone' => '380000000000',
            'delivery' => ['delivery_service_name' => 'ROZETKA Delivery', 'cost' => '0.00', 'city' => ['name_ua' => 'Київ']],
            'payment' => ['payment_method_name' => 'Apple Pay', 'payment_type' => 'apple_pay'],
            'status_payment' => ['name' => 'paid', 'created_at' => '2026-10-27 06:35:42'],
            'purchases' => [['quantity' => 2, 'cost' => '1250.00', 'cost_with_discount' => '1200.00', 'item_name' => 'Serum', 'item' => ['name_ua' => 'Сироватка', 'article' => 'SR-1']]],
            ...$overrides,
        ];
    }

    private function fake(array $byType, int $status = 200): void
    {
        Http::fake([
            'store.example.test/*' => Http::response([], 200, ['X-WP-TotalPages' => 1]),
            'api-seller.rozetka.com.ua/sites' => Http::response(['success' => true, 'content' => ['access_token' => 'fixture-token']]),
            'api-seller.rozetka.com.ua/orders/search*' => function (Request $request) use ($byType, $status) {
                parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);

                return Http::response(['success' => true, 'content' => ['orders' => $byType[(int) $query['type']] ?? [], '_meta' => ['pageCount' => 1]]], $status);
            },
            'api-seller.rozetka.com.ua/orders/909923847*' => Http::response(['success' => true, 'content' => $this->order()]),
        ]);
    }

    public function test_table_reads_every_status_group_with_get_only(): void
    {
        $this->reader();
        $this->fake([1 => [$this->order(['id' => 1, 'status' => 82, 'status_group' => 1])], 2 => [$this->order()], 3 => [$this->order(['id' => 3, 'status' => 45, 'status_group' => 3])]]);
        $this->getJson('/api/v1/orders?table=1&sort=number&direction=desc')->assertOk()
            ->assertJsonPath('total', 3)->assertJsonPath('unavailableSources', [])
            ->assertJsonPath('orders.0.source', 'rozetka')->assertJsonPath('orders.0.status', 'rozetka-6')
            ->assertJsonPath('orders.0.statusKey', 'completed')->assertJsonPath('orders.0.total', '1200.00')
            ->assertJsonPath('orders.0.paymentStatus', 'paid')->assertJsonPath('orders.0.carrier', 'rozetka')
            ->assertJsonPath('orders.0.trackingNumber', 'RZD-123456789')
            ->assertJsonPath('orders.1.statusKey', 'cancelled')->assertJsonPath('orders.2.deliveryStatus', 'in_transit');
        Http::assertSent(fn (Request $request): bool => ! str_contains($request->url(), 'rozetka') || $request->method() === 'GET' || str_ends_with($request->url(), '/sites'));
    }

    public function test_unreachable_rozetka_keeps_the_store_and_is_reported(): void
    {
        $this->reader();
        $this->fake([], 500);
        $this->getJson('/api/v1/orders?table=1')->assertOk()->assertJsonPath('unavailableSources', ['rozetka']);
        $this->getJson('/api/v1/orders/overview?period=week')->assertOk()->assertJsonPath('unavailableSources', ['rozetka']);
    }

    public function test_overview_counts_rozetka_orders_and_detail_shows_lines(): void
    {
        $this->reader();
        $this->fake([2 => [$this->order()]]);
        $this->getJson('/api/v1/orders/overview?period=week')->assertOk()
            ->assertJsonPath('groups.0.orderCount', 1)->assertJsonPath('groups.0.orderValue', '1200.0000')->assertJsonPath('groups.0.paidCount', 1);
        $this->getJson('/api/v1/orders/rozetka/909923847')->assertOk()
            ->assertJsonPath('lines.0.name', 'Сироватка')->assertJsonPath('lines.0.quantity', 2)
            ->assertJsonPath('timeline.1.state', 'paid')->assertJsonPath('timeline.4.done', true);
    }

    public function test_completed_cash_on_delivery_and_bank_transfer_count_as_paid_but_unrecorded_card_does_not(): void
    {
        $this->reader();
        $unpaid = ['status_payment' => null];
        $this->fake([2 => [
            $this->order(['id' => 1, ...$unpaid, 'payment' => ['payment_method_name' => 'Cash', 'payment_type' => 'cash']]),
            $this->order(['id' => 2, ...$unpaid, 'payment' => ['payment_method_name' => 'Оплата на рахунок продавця', 'payment_type' => 'no_cash']]),
            $this->order(['id' => 3, ...$unpaid]),
        ]]);
        $this->getJson('/api/v1/orders?table=1&sort=number&direction=asc')->assertOk()
            ->assertJsonPath('orders.0.paymentStatus', 'paid')->assertJsonPath('orders.1.paymentStatus', 'paid')
            ->assertJsonPath('orders.2.paymentStatus', 'unrecorded');
    }
}
