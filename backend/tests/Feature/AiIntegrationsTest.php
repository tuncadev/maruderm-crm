<?php

namespace Tests\Feature;

use App\AiReasoning;
use App\CreateStaffUser;
use App\Models\AiIntegration;
use App\RoleName;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class AiIntegrationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Http::preventStrayRequests();
    }

    private function reader(RoleName $role = RoleName::Root, int $index = 0): void
    {
        $user = app(CreateStaffUser::class)->create(['username' => 'reader'.$index, 'email' => 'reader'.$index.'@example.test', 'name' => 'Reader'], 'FixturePassword!', $role);
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);
    }

    private function input(array $changes = []): array
    {
        return [...['revision' => 0, 'enabled' => true, 'api_key' => 'fixture-private-key', 'settings' => ['model' => 'fixture-model', 'timeout' => 30]], ...$changes];
    }

    public function test_guests_cannot_read_write_or_test_credentials(): void
    {
        $this->getJson('/api/v1/ai-integrations')->assertUnauthorized()->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('/api/v1/ai-integrations/openai')->assertUnauthorized();
        $this->putJson('/api/v1/ai-integrations/openai', $this->input())->assertUnauthorized();
        $this->postJson('/api/v1/ai-integrations/openai/test')->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_all_non_root_roles_are_denied(): void
    {
        foreach ([RoleName::Administrator, RoleName::Manager, RoleName::SalesAgent, RoleName::WarehouseOperator, RoleName::Accountant, RoleName::Viewer] as $index => $role) {
            $this->reader($role, $index);
            $this->getJson('/api/v1/ai-integrations')->assertForbidden();
            $this->getJson('/api/v1/ai-integrations/openai')->assertForbidden();
            $this->putJson('/api/v1/ai-integrations/openai', $this->input())->assertForbidden();
            $this->postJson('/api/v1/ai-integrations/openai/test')->assertForbidden();
        }
        $this->assertDatabaseCount('ai_integrations', 0);
        Http::assertNothingSent();
    }

    public function test_root_gets_disabled_defaults_without_creating_records(): void
    {
        $this->reader();
        $this->getJson('/api/v1/ai-integrations')->assertOk()->assertJsonCount(3)->assertJsonPath('0.provider', 'openai')
            ->assertJsonPath('1.provider', 'anthropic')->assertJsonPath('2.provider', 'gemini')->assertJsonPath('0.enabled', false)
            ->assertJsonPath('0.hasKey', false)->assertJsonPath('0.settings.timeout', 30);
        $this->assertDatabaseCount('ai_integrations', 0);
        Http::assertNothingSent();
    }

    public function test_credentials_are_encrypted_and_never_returned_or_audited_in_plaintext(): void
    {
        $this->reader();
        $this->putJson('/api/v1/ai-integrations/openai', $this->input())->assertOk()->assertJsonPath('hasKey', true)
            ->assertJsonPath('keyPreview', 'fix••••••••key')->assertJsonMissingPath('api_key')->assertDontSee('fixture-private-key')->assertHeader('Cache-Control', 'no-store, private');
        $ciphertext = DB::table('ai_integrations')->value('api_key');
        $this->assertNotSame('fixture-private-key', $ciphertext);
        $this->assertSame('fixture-private-key', Crypt::decryptString($ciphertext));
        $this->assertArrayNotHasKey('api_key', AiIntegration::first()->toArray());
        $this->getJson('/api/v1/ai-integrations/openai')->assertOk()->assertDontSee('fixture-private-key');
        $this->getJson('/api/v1/ai-integrations')->assertOk()->assertDontSee('fixture-private-key');
        $this->assertStringNotContainsString('fixture-private-key', DB::table('staff_events')->where('action', 'ai_integration_updated')->value('metadata'));
        Http::assertNothingSent();
    }

    public function test_short_credentials_remain_fully_masked_and_previews_follow_replacement(): void
    {
        $this->reader();
        $this->putJson('/api/v1/ai-integrations/openai', $this->input(['api_key' => 'abc123']))->assertOk()
            ->assertJsonPath('keyPreview', '••••••••')->assertDontSee('abc123');
        $this->putJson('/api/v1/ai-integrations/openai', $this->input(['revision' => 1, 'api_key' => 'new-fixture-end']))->assertOk()
            ->assertJsonPath('keyPreview', 'new••••••••end')->assertDontSee('new-fixture-end');
        $this->getJson('/api/v1/ai-integrations')->assertOk()->assertJsonPath('0.keyPreview', 'new••••••••end');
    }

    public function test_blank_preserves_replacement_resets_check_and_removal_disables(): void
    {
        $this->reader();
        $this->putJson('/api/v1/ai-integrations/openai', $this->input())->assertOk();
        $this->putJson('/api/v1/ai-integrations/openai', $this->input(['revision' => 1, 'api_key' => '']))->assertOk()->assertJsonPath('revision', 2);
        $this->assertSame('fixture-private-key', AiIntegration::first()->api_key);
        AiIntegration::first()->update(['test_status' => 'verified', 'last_tested_at' => now()]);
        $this->putJson('/api/v1/ai-integrations/openai', $this->input(['revision' => 2, 'api_key' => 'fixture-replacement']))->assertOk()
            ->assertJsonPath('testStatus', 'untested')->assertJsonPath('lastTestedAt', null);
        $this->assertSame('fixture-replacement', AiIntegration::first()->api_key);
        $data = $this->input(['revision' => 3, 'remove_key' => true]);
        unset($data['api_key']);
        $this->putJson('/api/v1/ai-integrations/openai', $data)->assertOk()->assertJsonPath('hasKey', false)->assertJsonPath('keyPreview', null)->assertJsonPath('enabled', false);
        $this->assertNull(DB::table('ai_integrations')->value('api_key'));
    }

    public function test_enable_requires_key_and_model_and_stale_saves_are_rejected(): void
    {
        $this->reader();
        $this->putJson('/api/v1/ai-integrations/openai', $this->input(['api_key' => '']))->assertUnprocessable();
        $this->putJson('/api/v1/ai-integrations/openai', $this->input(['settings' => ['model' => '', 'timeout' => 30]]))->assertUnprocessable();
        $this->assertDatabaseCount('ai_integrations', 0);
        $this->putJson('/api/v1/ai-integrations/openai', $this->input())->assertOk();
        $this->putJson('/api/v1/ai-integrations/openai', $this->input(['api_key' => 'stale-key']))->assertConflict();
        $this->assertSame('fixture-private-key', AiIntegration::first()->api_key);
    }

    public function test_header_injection_custom_urls_and_foreign_provider_fields_are_rejected(): void
    {
        $this->reader();
        $this->putJson('/api/v1/ai-integrations/openai', $this->input(['api_key' => "fixture\r\nInjected:value"]))->assertUnprocessable();
        $this->putJson('/api/v1/ai-integrations/openai', $this->input(['settings' => ['model' => 'fixture', 'timeout' => 30, 'endpoint' => 'http://127.0.0.1']]))->assertUnprocessable();
        $this->putJson('/api/v1/ai-integrations/gemini', $this->input(['settings' => ['model' => 'fixture', 'timeout' => 30, 'organization' => 'org-1']]))->assertUnprocessable();
        $this->getJson('/api/v1/ai-integrations/other')->assertNotFound();
        $this->postJson('/api/v1/ai-integrations/openai/test')->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_openai_check_uses_only_get_with_header_credentials_and_safe_model_ids(): void
    {
        $this->reader();
        $this->putJson('/api/v1/ai-integrations/openai', $this->input(['settings' => ['model' => 'fixture', 'timeout' => 15, 'organization' => 'org-fixture', 'project' => 'proj-fixture']]))->assertOk();
        Http::fake(['api.openai.com/v1/models' => Http::response(['data' => [['id' => 'fixture-model', 'private' => 'hidden'], ['id' => '<script>bad</script>']]])]);
        $this->postJson('/api/v1/ai-integrations/openai/test')->assertOk()->assertJsonPath('status', 'verified')
            ->assertJsonPath('models.0', 'fixture-model')->assertJsonCount(1, 'models')->assertDontSee('fixture-private-key')->assertDontSee('hidden');
        Http::assertSent(fn ($request) => $request->method() === 'GET' && $request->url() === 'https://api.openai.com/v1/models'
            && $request->hasHeader('Authorization', 'Bearer fixture-private-key') && $request->hasHeader('OpenAI-Organization', 'org-fixture')
            && $request->hasHeader('OpenAI-Project', 'proj-fixture') && $request->body() === '');
        $this->assertSame('verified', AiIntegration::first()->test_status);
    }

    public function test_anthropic_and_gemini_use_isolated_provider_headers(): void
    {
        $this->reader();
        $this->putJson('/api/v1/ai-integrations/anthropic', $this->input(['settings' => ['model' => 'fixture', 'timeout' => 30, 'workspace' => 'wrkspc_fixture']]))->assertOk();
        $this->putJson('/api/v1/ai-integrations/gemini', $this->input(['api_key' => 'gemini-fixture-key']))->assertOk();
        Http::fake(['api.anthropic.com/*' => fn ($request) => Http::response(($request['after_id'] ?? null) ? ['data' => [['id' => 'claude-second']], 'has_more' => false] : ['data' => [['id' => 'claude-fixture']], 'has_more' => true, 'last_id' => 'claude-fixture']),
            'generativelanguage.googleapis.com/*' => Http::response(['models' => [['name' => 'models/gemini-fixture']]])]);
        $this->postJson('/api/v1/ai-integrations/anthropic/test')->assertOk()->assertJsonPath('models.0', 'claude-fixture')->assertJsonCount(2, 'models')->assertJsonPath('modelsLimited', false);
        $this->postJson('/api/v1/ai-integrations/gemini/test')->assertOk()->assertJsonPath('models.0', 'gemini-fixture');
        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://api.anthropic.com/v1/models')
            && $request->hasHeader('anthropic-version', '2026-10-21') && $request->hasHeader('anthropic-workspace-id', 'wrkspc_fixture')
            && $request->hasHeader('Authorization', 'Bearer fixture-private-key'));
        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://generativelanguage.googleapis.com/v1beta/models')
            && $request->method() === 'GET' && $request->hasHeader('x-goog-api-key', 'gemini-fixture-key') && ! str_contains($request->url(), 'gemini-fixture-key'));
    }

    public function test_gemini_dropdown_directory_includes_every_page_without_the_old_200_model_cap(): void
    {
        $this->reader();
        $this->putJson('/api/v1/ai-integrations/gemini', $this->input())->assertOk();
        Http::fake(['generativelanguage.googleapis.com/*' => function ($request) {
            if ($request['pageToken'] ?? null) {
                return Http::response(['models' => [['name' => 'models/gemini-final']]]);
            }

            return Http::response(['models' => array_map(fn ($id) => ['name' => 'models/gemini-'.$id], range(1, 250)), 'nextPageToken' => 'next-page']);
        }]);
        $response = $this->postJson('/api/v1/ai-integrations/gemini/test')->assertOk()
            ->assertJsonPath('status', 'verified')->assertJsonCount(251, 'models')->assertJsonPath('modelsLimited', false);
        $this->assertContains('gemini-final', $response->json('models'));
        Http::assertSentCount(2);
    }

    public function test_incomplete_model_directory_is_not_offered_as_available_choices(): void
    {
        $this->reader();
        $this->putJson('/api/v1/ai-integrations/anthropic', $this->input())->assertOk();
        Http::fake(['api.anthropic.com/*' => Http::response(['data' => [['id' => 'fixture']], 'has_more' => true, 'last_id' => 'repeated'])]);
        $this->postJson('/api/v1/ai-integrations/anthropic/test')->assertOk()
            ->assertJsonPath('status', 'invalid_response')->assertJsonCount(0, 'models');
        Http::assertSentCount(2);
    }

    public function test_reasoning_levels_are_model_specific_and_persisted_with_server_validation(): void
    {
        $this->reader();
        $settings = ['model' => 'gpt-6.1-sol', 'timeout' => 30, 'reasoning_effort' => 'high'];
        $this->putJson('/api/v1/ai-integrations/openai', $this->input(['settings' => $settings]))->assertOk()
            ->assertJsonPath('settings.reasoning_effort', 'high')->assertJsonPath('reasoningLevels', ['low', 'medium', 'high', 'xhigh', 'max']);
        $this->getJson('/api/v1/ai-integrations/openai')->assertOk()->assertJsonPath('settings.reasoning_effort', 'high');
        $settings['reasoning_effort'] = 'none';
        $this->putJson('/api/v1/ai-integrations/openai', $this->input(['revision' => 1, 'settings' => $settings]))->assertUnprocessable();
        $settings = ['model' => 'gemini-3-pro-preview', 'timeout' => 30, 'reasoning_effort' => 'medium'];
        $this->putJson('/api/v1/ai-integrations/gemini', $this->input(['settings' => $settings]))->assertUnprocessable();
        $settings['reasoning_effort'] = 'low';
        $this->putJson('/api/v1/ai-integrations/gemini', $this->input(['settings' => $settings]))->assertOk()->assertJsonPath('reasoningLevels', ['low', 'high']);
        $settings = ['model' => 'unknown-model', 'timeout' => 30, 'reasoning_effort' => 'high'];
        $this->putJson('/api/v1/ai-integrations/anthropic', $this->input(['settings' => $settings]))->assertUnprocessable();
        $settings['reasoning_effort'] = '';
        $this->putJson('/api/v1/ai-integrations/anthropic', $this->input(['settings' => $settings]))->assertOk()->assertJsonPath('reasoningLevels', []);
        Http::assertNothingSent();
    }

    public function test_model_directory_supplies_reasoning_choices_and_snapshot_aliases_resolve(): void
    {
        $this->reader();
        $this->putJson('/api/v1/ai-integrations/anthropic', $this->input())->assertOk();
        Http::fake(['api.anthropic.com/*' => Http::response(['data' => [['id' => 'claude-opus-4-6-20260205'], ['id' => 'claude-haiku-4-5']]])]);
        $response = $this->postJson('/api/v1/ai-integrations/anthropic/test')->assertOk();
        $this->assertSame(['low', 'medium', 'high', 'max'], $response->json('modelReasoning')['claude-opus-4-6-20260205']);
        $this->assertSame([], $response->json('modelReasoning')['claude-haiku-4-5']);
        $this->assertSame(['none', 'low', 'medium', 'high', 'xhigh'], AiReasoning::levels('openai', 'gpt-5.4-2026-03-05'));
        $this->assertSame([], AiReasoning::levels('openai', 'gpt-5.4-chat-latest'));
    }

    public function test_anthropic_unscoped_key_reports_workspace_requirement_without_exposing_response(): void
    {
        $this->reader();
        $this->putJson('/api/v1/ai-integrations/anthropic', $this->input())->assertOk();
        Http::fake(['api.anthropic.com/*' => Http::response(['error' => [
            'message' => 'Set anthropic-workspace-id for this key. fixture-private-key',
        ]], 400)]);
        $this->postJson('/api/v1/ai-integrations/anthropic/test')->assertOk()
            ->assertJsonPath('status', 'workspace_required')->assertJsonPath('integration.testStatus', 'workspace_required')
            ->assertDontSee('fixture-private-key')->assertJsonCount(0, 'models');
    }

    public function test_errors_and_network_exceptions_never_expose_or_log_credentials(): void
    {
        $this->reader();
        $this->putJson('/api/v1/ai-integrations/openai', $this->input())->assertOk();
        Log::spy();
        Http::fakeSequence()->push(['error' => 'fixture-private-key'], 401)->push(['error' => 'fixture-private-key'], 429)->push(['unexpected' => 'fixture-private-key'], 200);
        foreach (['rejected', 'rate_limited', 'invalid_response'] as $status) {
            $this->postJson('/api/v1/ai-integrations/openai/test')->assertOk()->assertJsonPath('status', $status)->assertDontSee('fixture-private-key');
        }
        Http::fake(fn () => throw new ConnectionException('fixture-private-key'));
        $this->postJson('/api/v1/ai-integrations/openai/test')->assertOk()->assertJsonPath('status', 'unavailable')->assertDontSee('fixture-private-key');
        Log::shouldNotHaveReceived('error');
        Log::shouldNotHaveReceived('warning');
    }

    public function test_redirects_are_disabled(): void
    {
        $this->reader();
        $this->putJson('/api/v1/ai-integrations/openai', $this->input())->assertOk();
        Http::fake(function ($request, $options) {
            $this->assertFalse($options['allow_redirects']);

            return Http::response('', 302, ['Location' => 'https://other.example.test']);
        });
        $this->postJson('/api/v1/ai-integrations/openai/test')->assertOk()->assertJsonPath('status', 'unavailable');
        Http::assertSentCount(1);
    }

    public function test_inflight_check_cannot_verify_replacement_credentials(): void
    {
        $this->reader();
        $this->putJson('/api/v1/ai-integrations/openai', $this->input())->assertOk();
        Http::fake(function () {
            AiIntegration::first()->update(['api_key' => 'new-fixture-key', 'revision' => 2]);

            return Http::response(['data' => [['id' => 'fixture']]]);
        });
        $this->postJson('/api/v1/ai-integrations/openai/test')->assertConflict();
        $this->assertSame('untested', AiIntegration::first()->test_status);
        $this->assertSame('new-fixture-key', AiIntegration::first()->api_key);
    }
}
