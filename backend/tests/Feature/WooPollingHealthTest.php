<?php

namespace Tests\Feature;

use App\CreateStaffUser;
use App\Models\CommerceSyncState;
use App\Models\User;
use App\OrderMirror;
use App\RoleName;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WooPollingHealthTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/api/v1/orders/sources/woocommerce/polling-health';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        config(['order-sync.enabled' => true, 'services.woocommerce.url' => 'https://private-woo.example.test',
            'services.woocommerce.key' => 'ck_private_fixture', 'services.woocommerce.secret' => 'cs_private_fixture']);
        CarbonImmutable::setTestNow('2026-11-30T12:00:00Z');
        Http::fake();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_public_liveness_is_unchanged_and_anonymous_staff_health_is_denied(): void
    {
        $this->getJson('/api/v1/health')->assertOk()->assertExactJson(['status' => 'ok', 'service' => 'maruderm-crm']);
        $this->getJson(self::PATH)->assertUnauthorized();
        $this->assertDatabaseCount('commerce_sync_states', 0);
        Http::assertNothingSent();
    }

    public function test_active_unauthorized_staff_and_invalidated_sessions_cannot_read_polling_health(): void
    {
        $this->staff(RoleName::Viewer, 'viewer');
        $this->getJson(self::PATH)->assertForbidden();
        $this->staff(RoleName::Administrator, 'admin');
        $this->withSession(['staff_version' => -1])->getJson(self::PATH)->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_current_scope_success_is_visible_but_does_not_prove_a_monitor_is_running(): void
    {
        $this->staff(RoleName::Administrator, 'admin');
        $row = $this->record(['watermark' => '2026-11-30T11:59:00Z', 'last_attempt_at' => '2026-11-30T11:59:30Z',
            'last_success_at' => '2026-11-30T11:59:31Z', 'backfill_complete' => true]);
        $before = $row->refresh()->getRawOriginal();
        $this->getJson(self::PATH.'?scope=private-fixture')
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertExactJson([
                'scope' => 'woocommerce_polling', 'state' => 'unknown', 'reasons' => ['monitor_missing'],
                'checkedAt' => '2026-11-30T12:00:00Z',
                'evidence' => ['monitorObservedAt' => null, 'workerHeartbeatAt' => '2026-11-30T11:59:30Z',
                    'lastAttemptAt' => '2026-11-30T11:59:30Z', 'lastSuccessAt' => '2026-11-30T11:59:31Z',
                    'sourceWatermarkAt' => '2026-11-30T11:59:00Z', 'latestOutcome' => 'verified_success',
                    'recordedFailure' => null, 'sourceCoverageComplete' => true],
            ])->assertDontSee($row->getKey())->assertDontSee('private-woo')->assertDontSee('cs_private_fixture');
        $this->assertSame($before, $row->fresh()->getRawOriginal());
        Http::assertNothingSent();
    }

    public function test_stale_source_and_prior_error_are_visible_without_leaking_raw_error(): void
    {
        $this->staff(RoleName::Root, 'root');
        $this->record(['watermark' => '2026-11-30T11:50:00Z', 'last_attempt_at' => '2026-11-30T11:59:30Z',
            'last_success_at' => '2026-11-30T11:55:00Z', 'backfill_complete' => true,
            'last_error' => 'private error with token=123']);
        $this->getJson(self::PATH)->assertOk()->assertJsonPath('state', 'unknown')
            ->assertJsonPath('evidence.latestOutcome', null)->assertJsonPath('evidence.recordedFailure', 'unclassified_failure')
            ->assertJsonPath('evidence.lastSuccessAt', '2026-11-30T11:55:00Z')
            ->assertJsonPath('reasons', ['monitor_missing', 'recorded_unclassified_failure', 'source_watermark_stale', 'latest_outcome_unproven'])
            ->assertDontSee('token=123')->assertDontSee('private error');
        Http::assertNothingSent();
    }

    public function test_missing_state_does_not_create_a_row_or_read_a_foreign_scope_and_disabled_does_not_claim_activity(): void
    {
        $this->staff(RoleName::Administrator, 'admin');
        CommerceSyncState::create(['scope' => 'foreign-fixture', 'watermark' => '2026-11-30T11:59:04Z']);
        $this->getJson(self::PATH.'?scope=foreign-fixture')->assertOk()->assertJsonPath('state', 'unknown')
            ->assertJsonPath('evidence.sourceWatermarkAt', null)->assertDontSee('foreign-fixture');
        $this->assertDatabaseCount('commerce_sync_states', 1);
        config(['order-sync.enabled' => false]);
        $this->getJson(self::PATH)->assertOk()->assertJsonPath('state', 'disabled')->assertJsonPath('reasons', ['worker_disabled']);
        $this->assertDatabaseCount('commerce_sync_states', 1);
        Http::assertNothingSent();
    }

    public function test_unavailable_polling_state_fails_closed_with_a_safe_response(): void
    {
        $this->staff(RoleName::Administrator, 'admin');
        $mirror = $this->mock(OrderMirror::class);
        $mirror->shouldReceive('enabled')->once()->andReturn(true);
        $mirror->shouldReceive('storedPollingState')->once()->andThrow(new \RuntimeException('synthetic private database detail'));

        $this->getJson(self::PATH)->assertServiceUnavailable()
            ->assertExactJson(['code' => 'polling_health_unavailable'])->assertDontSee('private database detail');
        Http::assertNothingSent();
    }

    private function record(array $attributes): CommerceSyncState
    {
        return CommerceSyncState::create(['scope' => app(OrderMirror::class)->scope(), ...$attributes]);
    }

    private function staff(RoleName $role, string $name): User
    {
        $user = app(CreateStaffUser::class)->create([
            'username' => $name, 'email' => $name.'@example.test', 'name' => ucfirst($name),
        ], 'FixturePassword!', $role);
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);

        return $user;
    }
}
