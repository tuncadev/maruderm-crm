<?php

namespace Tests\Feature;

use App\CreateStaffUser;
use App\Models\MarketplaceConnection;
use App\Models\MarketplaceResource;
use App\PublicDocumentCheck;
use App\RoleName;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MarketplaceIntegrationsTest extends TestCase
{
    use RefreshDatabase;

    private string $base = '/api/v1/marketplace-integrations/prom';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Http::preventStrayRequests();
        Storage::fake('local');
    }

    private function reader(RoleName $role = RoleName::Root, int $index = 0): void
    {
        $user = app(CreateStaffUser::class)->create(['username' => 'reader'.$index, 'email' => 'reader'.$index.'@example.test', 'name' => 'Reader'], 'FixturePassword!', $role);
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);
    }

    private function input(array $changes = []): array
    {
        return [...['client_label' => 'Fixture client', 'seller_id' => 'company-123', 'api_key' => 'fixture-private-key', 'revision' => 0], ...$changes];
    }

    private function connection(array $changes = []): int
    {
        return $this->postJson($this->base.'/connections', $this->input($changes))->assertOk()->json('id');
    }

    private function checker(array $addresses = ['93.184.216.34']): PublicDocumentCheck
    {
        return new class($addresses) extends PublicDocumentCheck
        {
            public function __construct(private array $ips) {}

            protected function addresses(string $host): array
            {
                return filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->ips;
            }
        };
    }

    public function test_guest_and_all_non_root_roles_cannot_read_manage_check_or_download(): void
    {
        $this->getJson($this->base)->assertUnauthorized()->assertHeader('Cache-Control', 'no-store, private');
        $this->postJson($this->base.'/connections', $this->input())->assertUnauthorized();
        $this->getJson($this->base.'/resources/1/download')->assertUnauthorized();
        foreach ([RoleName::Administrator, RoleName::Manager, RoleName::SalesAgent, RoleName::WarehouseOperator, RoleName::Accountant, RoleName::Viewer] as $i => $role) {
            $this->reader($role, $i);
            $this->getJson($this->base)->assertForbidden();
            $this->getJson($this->base.'/agent-context')->assertForbidden();
            $this->postJson($this->base.'/connections', $this->input())->assertForbidden();
            $this->postJson($this->base.'/check-url', ['kind' => 'api'])->assertForbidden();
            $this->postJson($this->base.'/resources', [])->assertForbidden();
            $this->postJson($this->base.'/resources/1/approve')->assertForbidden();
            $this->getJson($this->base.'/resources/1/download')->assertForbidden();
        }
        Http::assertNothingSent();
    }

    public function test_prom_defaults_do_not_create_connections_or_claim_readiness(): void
    {
        $this->reader();
        $this->getJson($this->base)->assertOk()->assertJsonPath('provider', 'prom')
            ->assertJsonPath('apiDocumentationUrl', 'https://public-api.docs.prom.ua/')
            ->assertJsonCount(0, 'connections')->assertJsonCount(0, 'resources');
        $this->assertDatabaseCount('marketplace_connections', 0);
        $this->getJson('/api/v1/marketplace-integrations/rozetka')->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_separate_client_credentials_are_encrypted_masked_and_audited_without_secrets(): void
    {
        $this->reader();
        $id = $this->connection();
        $other = $this->connection(['client_label' => 'Other client', 'api_key' => 'other-secret-token']);
        $this->assertNotSame($id, $other);
        $row = DB::table('marketplace_connections')->where('id', $id)->first();
        $this->assertNotSame('fixture-private-key', $row->api_key);
        $this->assertSame('fixture-private-key', Crypt::decryptString($row->api_key));
        $this->assertArrayNotHasKey('api_key', MarketplaceConnection::find($id)->toArray());
        $this->getJson($this->base)->assertOk()->assertJsonPath('connections.0.keyPreview', 'fix••••••••key')
            ->assertDontSee('fixture-private-key')->assertDontSee('other-secret-token');
        $this->assertStringNotContainsString('fixture-private-key', DB::table('staff_events')->where('action', 'market_connection_saved')->value('metadata'));
    }

    public function test_key_preservation_removal_and_revision_conflicts(): void
    {
        $this->reader();
        $id = $this->connection();
        $this->putJson($this->base.'/connections/'.$id, $this->input(['revision' => 1, 'api_key' => '']))->assertOk()->assertJsonPath('hasKey', true);
        $this->assertSame('fixture-private-key', MarketplaceConnection::find($id)->api_key);
        $this->putJson($this->base.'/connections/'.$id, $this->input(['revision' => 1]))->assertConflict();
        $this->putJson($this->base.'/connections/'.$id, $this->input(['revision' => 2, 'api_key' => '', 'remove_key' => true]))->assertOk()
            ->assertJsonPath('hasKey', false)->assertJsonPath('status', 'not_tested');
        $this->postJson($this->base.'/connections/'.$id.'/test')->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_prom_tests_are_header_authenticated_gets_and_never_return_customer_or_product_payloads(): void
    {
        $this->reader();
        $id = $this->connection();
        Http::fake([
            'my.prom.ua/api/v1/products/list*' => Http::response(['products' => [['id' => 1, 'private' => 'product-private']]]),
            'my.prom.ua/api/v1/orders/list*' => Http::response(['orders' => [['email' => 'buyer-private@example.test']]]),
        ]);
        $this->postJson($this->base.'/connections/'.$id.'/test')->assertOk()->assertJsonPath('status', 'connected')
            ->assertJsonPath('checks.products', 'available')->assertJsonPath('checks.orders', 'available')
            ->assertDontSee('product-private')->assertDontSee('buyer-private')->assertDontSee('fixture-private-key');
        Http::assertSentCount(2);
        Http::assertSent(fn ($r) => $r->method() === 'GET' && $r->hasHeader('Authorization', 'Bearer fixture-private-key') && $r['limit'] == 1 && ! str_contains($r->url(), 'fixture-private-key'));
    }

    public function test_partial_permissions_and_rejected_tokens_are_not_reported_as_connected(): void
    {
        $this->reader();
        $id = $this->connection();
        Http::fakeSequence()->push(['products' => []])->push(['error' => 'fixture-private-key'], 403)->push(['error' => 'fixture-private-key'], 401);
        $this->postJson($this->base.'/connections/'.$id.'/test')->assertOk()->assertJsonPath('status', 'partial')->assertJsonPath('checks.orders', 'forbidden')->assertDontSee('fixture-private-key');
        $this->postJson($this->base.'/connections/'.$id.'/test')->assertOk()->assertJsonPath('status', 'rejected')->assertDontSee('fixture-private-key');
    }

    public function test_inflight_check_cannot_verify_replaced_credentials(): void
    {
        $this->reader();
        $id = $this->connection();
        Http::fake(function ($r) use ($id) {
            MarketplaceConnection::find($id)->update(['api_key' => 'replacement-key', 'revision' => 2]);

            return Http::response(str_contains($r->url(), '/products/') ? ['products' => []] : ['orders' => []]);
        });
        $this->postJson($this->base.'/connections/'.$id.'/test')->assertConflict();
        $this->assertSame('not_tested', MarketplaceConnection::find($id)->status);
    }

    public function test_injection_and_invalid_resource_uploads_are_rejected(): void
    {
        $this->reader();
        $this->postJson($this->base.'/connections', $this->input(['api_key' => "bad\r\nheader"]))->assertUnprocessable();
        $this->postJson($this->base.'/resources', ['kind' => 'example', 'title' => 'Example'])->assertUnprocessable();
        $this->post($this->base.'/resources', ['kind' => 'example', 'title' => 'Bad file', 'file' => UploadedFile::fake()->create('bad.php', 1, 'text/x-php')], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->post($this->base.'/resources', ['kind' => 'example', 'title' => 'Too big', 'file' => UploadedFile::fake()->create('big.csv', 10241, 'text/csv')], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertDatabaseCount('marketplace_resources', 0);
        Http::assertNothingSent();
    }

    public function test_private_file_upload_approval_context_and_archive_are_root_scoped(): void
    {
        $this->reader();
        $id = $this->post($this->base.'/resources', ['kind' => 'example', 'title' => 'Import fixture', 'file' => UploadedFile::fake()->create('example.csv', 1, 'text/csv')], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('status', 'draft')->assertJsonMissingPath('path')->json('id');
        $item = MarketplaceResource::find($id);
        Storage::disk('local')->assertExists($item->path);
        $this->assertSame(0600, fileperms(Storage::disk('local')->path($item->path)) & 0777);
        $this->getJson($this->base.'/agent-context')->assertOk()->assertJsonCount(0, 'resources')->assertJsonMissingPath('connections');
        $this->get($this->base.'/resources/'.$id.'/download')->assertOk()->assertDownload('example.csv')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->postJson($this->base.'/resources/'.$id.'/approve')->assertOk()->assertJsonPath('status', 'approved');
        $this->getJson($this->base.'/agent-context')->assertOk()->assertJsonCount(1, 'resources')->assertJsonPath('referenceDataOnly', true)->assertJsonMissingPath('resources.0.path');
        $this->postJson($this->base.'/resources/'.$id.'/archive')->assertOk();
        $this->getJson($this->base.'/agent-context')->assertOk()->assertJsonCount(0, 'resources');
        $this->getJson($this->base.'/resources/'.$id.'/download')->assertNotFound();
        Storage::disk('local')->assertExists($item->path);
    }

    public function test_notes_remain_plain_reference_data_and_cannot_be_self_approved_on_create(): void
    {
        $this->reader();
        $this->postJson($this->base.'/resources', ['kind' => 'solution', 'title' => 'Reviewed workaround', 'content' => '<script>example</script>', 'status' => 'approved', 'source_url' => 'https://example.com/reference', 'version' => 'v1'])
            ->assertCreated()->assertJsonPath('status', 'draft');
        $this->getJson($this->base.'/agent-context')->assertJsonCount(0, 'resources');
    }

    public function test_documentation_updates_reject_unsafe_syntax_and_stale_revisions(): void
    {
        $this->reader();
        $input = ['api_documentation_url' => 'http://127.0.0.1/', 'import_documentation_url' => 'https://example.com/import', 'revision' => 0];
        $this->putJson($this->base, $input)->assertUnprocessable();
        $input['api_documentation_url'] = 'https://example.com/api';
        $this->putJson($this->base, $input)->assertOk()->assertJsonPath('revision', 1);
        $this->putJson($this->base, $input)->assertConflict();
        Http::assertNothingSent();
    }

    public function test_url_checker_blocks_internal_and_mixed_dns_targets_without_http(): void
    {
        $checker = $this->checker();
        foreach (['http://example.com', 'https://user:pass@example.com', 'https://example.com:8443', 'https://127.0.0.1', 'https://169.254.169.254', 'https://[::1]', 'https://224.0.0.1', 'https://2130706433', 'https://0x7f.1'] as $url) {
            $this->assertSame('blocked', $checker->check($url)['status']);
        }
        $this->assertSame('blocked', $this->checker(['93.184.216.34', '10.1.2.3'])->check('https://example.com')['status']);
        Http::assertNothingSent();
    }

    public function test_public_doc_checks_pin_dns_send_no_credentials_and_do_not_follow_private_redirects(): void
    {
        $checker = $this->checker();
        Http::fake(function ($r, $options) {
            $this->assertFalse($options['allow_redirects']);
            $this->assertSame('', $options['proxy']);
            $this->assertSame(['example.com:443:93.184.216.34'], $options['curl'][CURLOPT_RESOLVE]);
            $this->assertFalse($r->hasHeader('Authorization'));

            return Http::response('', 302, ['Location' => 'https://127.0.0.1/private']);
        });
        $this->assertSame('blocked', $checker->check('https://example.com/docs')['status']);
        Http::assertSentCount(1);
    }

    public function test_url_check_reports_200_after_safe_redirect_without_saying_api_connected(): void
    {
        $this->reader();
        $this->app->instance(PublicDocumentCheck::class, $this->checker());
        Http::fakeSequence()->push('', 302, ['Location' => 'https://public-api.docs.prom.ua/final'])->push('', 200);
        $this->postJson($this->base.'/check-url', ['kind' => 'api'])->assertOk()->assertJsonPath('status', 'available')->assertJsonPath('httpStatus', 200);
        $this->getJson($this->base)->assertJsonPath('urlChecks.api.status', 'available')->assertJsonCount(0, 'connections');
        Http::assertSentCount(2);
    }
}
