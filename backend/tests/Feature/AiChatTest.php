<?php

namespace Tests\Feature;

use App\AiWorkspace;
use App\CreateStaffUser;
use App\Models\AiIntegration;
use App\RoleName;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class AiChatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Http::preventStrayRequests();
        config(['services.ai_workspace.enabled' => false]);
    }

    private function workspace(): string
    {
        $root = storage_path('framework/testing/ai-workspace');
        File::deleteDirectory($root);
        File::ensureDirectoryExists($root.'/app');
        File::put($root.'/app/Hello.php', "<?php\necho 'old';\n");
        File::put($root.'/.env', 'APP_KEY=fixture-secret');
        config(['services.ai_workspace' => ['enabled' => true, 'root' => $root]]);

        return $root;
    }

    private function claudeText(string $text): array
    {
        return ['content' => [['type' => 'text', 'text' => $text]], 'stop_reason' => 'end_turn'];
    }

    private function actAs(RoleName $role = RoleName::Root, int $index = 0): void
    {
        $user = app(CreateStaffUser::class)->create(['username' => 'chat'.$index, 'email' => 'chat'.$index.'@example.test', 'name' => 'Chat'], 'FixturePassword!', $role);
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);
    }

    private function integration(array $settings = []): void
    {
        AiIntegration::create(['provider' => 'anthropic', 'enabled' => true, 'api_key' => 'fixture-private-key', 'revision' => 1,
            'settings' => [...['model' => 'claude-opus-5-5', 'timeout' => 30, 'reasoning_effort' => 'high', 'instructions' => 'Fixture rules', 'apply_instructions' => false, 'workspace' => ''], ...$settings]]);
    }

    private function body(): array
    {
        return ['messages' => [['role' => 'user', 'content' => 'Hello']]];
    }

    public function test_guests_and_non_root_roles_cannot_chat(): void
    {
        $this->getJson('/api/v1/ai-chat')->assertUnauthorized();
        $this->postJson('/api/v1/ai-chat', $this->body())->assertUnauthorized();
        foreach ([RoleName::Administrator, RoleName::Manager, RoleName::Viewer] as $index => $role) {
            $this->actAs($role, $index);
            $this->getJson('/api/v1/ai-chat')->assertForbidden();
            $this->postJson('/api/v1/ai-chat', $this->body())->assertForbidden();
        }
        Http::assertNothingSent();
    }

    public function test_chat_is_unavailable_without_an_enabled_integration(): void
    {
        $this->actAs();
        $this->getJson('/api/v1/ai-chat')->assertOk()->assertJsonPath('0.provider', 'anthropic')->assertJsonPath('0.available', false)->assertJsonPath('1.provider', 'openai');
        $this->postJson('/api/v1/ai-chat', $this->body())->assertStatus(409);
        Http::assertNothingSent();
    }

    public function test_invalid_conversations_are_rejected(): void
    {
        $this->actAs();
        $this->integration();
        $this->postJson('/api/v1/ai-chat', ['messages' => [['role' => 'system', 'content' => 'x']]])->assertUnprocessable();
        $this->postJson('/api/v1/ai-chat', ['messages' => [['role' => 'assistant', 'content' => 'x']]])->assertUnprocessable();
        $this->postJson('/api/v1/ai-chat', ['messages' => [['role' => 'user', 'content' => str_repeat('a', 8001)]]])->assertUnprocessable();
        $this->postJson('/api/v1/ai-chat', [...$this->body(), 'provider' => 'gemini'])->assertUnprocessable();
        $this->postJson('/api/v1/ai-chat', [...$this->body(), 'provider' => 'openai'])->assertStatus(409);
        Http::assertNothingSent();
    }

    public function test_reply_is_relayed_without_applying_instructions_while_testing(): void
    {
        $this->actAs();
        $this->integration();
        Http::fake(['api.anthropic.com/v1/messages' => Http::response($this->claudeText('Hi there'))]);
        $this->getJson('/api/v1/ai-chat')->assertOk()->assertJsonPath('0.available', true)->assertJsonPath('0.instructionsApplied', false)
            ->assertJsonPath('0.fileTools', false)->assertJsonPath('1.available', false);
        $content = $this->post('/api/v1/ai-chat', $this->body())->assertOk()->streamedContent();
        $this->assertStringContainsString('"text":"Hi there"', $content);
        $this->assertStringContainsString('"type":"done","stop":"end_turn"', $content);
        $this->assertStringNotContainsString('fixture-private-key', $content);
        Http::assertSent(fn (ClientRequest $request) => $request->header('x-api-key')[0] === 'fixture-private-key'
            && $request['output_config']['effort'] === 'high' && $request['fallbacks'] === 'default'
            && ! str_contains($request['system'], 'Fixture rules') && ! isset($request['tools']));
        $this->assertDatabaseHas('staff_events', ['action' => 'ai_chat_message']);
    }

    public function test_saved_instructions_are_sent_once_applied(): void
    {
        $this->actAs();
        $this->integration(['apply_instructions' => true]);
        Http::fake(['api.anthropic.com/v1/messages' => Http::response('', 401)]);
        $content = $this->post('/api/v1/ai-chat', $this->body())->assertOk()->streamedContent();
        $this->assertStringContainsString('"code":"rejected"', $content);
        Http::assertSent(fn (ClientRequest $request) => str_contains($request['system'], 'Fixture rules'));
    }

    public function test_model_requested_edits_are_denied_even_when_file_tools_are_enabled(): void
    {
        $this->actAs();
        $this->integration();
        $root = $this->workspace();
        Http::fake(['api.anthropic.com/v1/messages' => Http::sequence()
            ->push(['content' => [['type' => 'thinking', 'thinking' => '', 'signature' => 'sig'], ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'edit_file',
                'input' => ['path' => 'app/Hello.php', 'old_text' => "'old'", 'new_text' => "'new'"]]], 'stop_reason' => 'tool_use'])
            ->push($this->claudeText('Updated app/Hello.php.'))]);
        $content = $this->post('/api/v1/ai-chat', $this->body())->assertOk()->streamedContent();
        $this->assertStringContainsString('"type":"tool","name":"edit_file","path":"app\/Hello.php","ok":false', $content);
        $this->assertStringContainsString('Updated app\/Hello.php.', $content);
        $this->assertStringContainsString("'old'", File::get($root.'/app/Hello.php'));
        $this->assertDatabaseMissing('staff_events', ['action' => 'ai_file_changed']);
        Http::assertSent(fn (ClientRequest $request) => count($request['messages']) === 3
            && $request['messages'][1]['content'][0]['type'] === 'thinking'
            && $request['messages'][2]['content'][0]['tool_use_id'] === 'toolu_1' && $request['messages'][2]['content'][0]['is_error'] === true);
    }

    public function test_file_tools_cannot_leave_the_root_or_read_secrets(): void
    {
        $root = $this->workspace();
        $workspace = AiWorkspace::fromConfig();
        $this->assertFalse($workspace->run('read_file', ['path' => '../.env'])['ok']);
        $this->assertFalse($workspace->run('read_file', ['path' => '.env'])['ok']);
        $this->assertFalse($workspace->run('write_file', ['path' => '.env', 'content' => 'x'])['ok']);
        $this->assertFalse($workspace->run('write_file', ['path' => '/etc/../../outside.txt', 'content' => 'x'])['ok']);
        $this->assertStringNotContainsString('.env', $workspace->run('list_directory', ['path' => '.'])['output']);
        $this->assertStringNotContainsString('fixture-secret', $workspace->run('search', ['pattern' => 'APP_KEY', 'path' => '.'])['output']);
        $this->assertFalse($workspace->run('write_file', ['path' => 'new/Note.txt', 'content' => 'hi'])['ok']);
        $this->assertFileDoesNotExist($root.'/new/Note.txt');
        File::ensureDirectoryExists($root.'/storage/logs');
        File::put($root.'/storage/logs/application.log', 'fixture-secret');
        $this->assertFalse($workspace->run('read_file', ['path' => 'storage/logs/application.log'])['ok']);
        $this->assertStringNotContainsString('fixture-secret', $workspace->run('search', ['pattern' => 'fixture-secret', 'glob' => '*'])['output']);
        $this->assertStringContainsString("1\t<?php", $workspace->run('read_file', ['path' => 'app/Hello.php'])['output']);
        $this->assertFalse($workspace->run('edit_file', ['path' => 'app/Hello.php', 'old_text' => 'missing', 'new_text' => 'x'])['ok']);
        $this->assertStringContainsString("echo 'old'", $workspace->run('search', ['pattern' => 'echo', 'path' => '.', 'glob' => '*.php'])['output']);
        File::ensureDirectoryExists($root.'/backend/private');
        File::put($root.'/backend/private/credentials.php', '<?php /* fixture-secret */');
        $this->assertStringNotContainsString('fixture-secret', $workspace->run('search', ['pattern' => 'fixture-secret', 'path' => 'backend', 'glob' => '*.php'])['output']);
        symlink($root.'/backend/private/credentials.php', $root.'/app/alias.php');
        $this->assertFalse($workspace->run('read_file', ['path' => 'app/alias.php'])['ok']);

    }

    public function test_missing_search_dependency_reports_unavailability_without_exposing_process_errors(): void
    {
        $this->workspace();
        Process::fake(['*' => Process::result(errorOutput: 'fixture-secret process failure', exitCode: 127)]);
        $result = AiWorkspace::fromConfig()->run('search', ['pattern' => 'echo', 'glob' => '*.php']);
        $this->assertFalse($result['ok']);
        $this->assertSame('Error: Source search is unavailable.', $result['output']);
        $this->assertFalse($result['changed']);
    }

    public function test_openai_runs_function_calls_through_the_responses_api(): void
    {
        $this->actAs();
        AiIntegration::create(['provider' => 'openai', 'enabled' => true, 'api_key' => 'fixture-openai-key', 'revision' => 1,
            'settings' => ['model' => 'gpt-6.1-sol', 'timeout' => 30, 'reasoning_effort' => 'low', 'instructions' => '', 'apply_instructions' => false, 'organization' => '', 'project' => 'proj_fixture']]);
        $this->workspace();
        Http::fake(['api.openai.com/v1/responses' => Http::sequence()
            ->push(['status' => 'completed', 'output' => [['type' => 'reasoning', 'id' => 'rs_1', 'encrypted_content' => 'enc'],
                ['type' => 'function_call', 'call_id' => 'call_1', 'name' => 'read_file', 'arguments' => '{"path":"app/Hello.php"}']]])
            ->push(['status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'It echoes old.']]]]])]);
        $content = $this->post('/api/v1/ai-chat', [...$this->body(), 'provider' => 'openai'])->assertOk()->streamedContent();
        $this->assertStringContainsString('"name":"read_file"', $content);
        $this->assertStringContainsString('It echoes old.', $content);
        Http::assertSent(fn (ClientRequest $request) => $request->hasHeader('Authorization', 'Bearer fixture-openai-key')
            && $request->header('OpenAI-Project')[0] === 'proj_fixture' && $request['store'] === false
            && $request['include'] === ['reasoning.encrypted_content'] && $request['tools'][0]['type'] === 'function');
        Http::assertSent(fn (ClientRequest $request) => count($request['input']) === 4 && $request['input'][3]['type'] === 'function_call_output'
            && str_contains($request['input'][3]['output'], "echo 'old'"));
    }

    public function test_exhausted_openai_quota_is_reported_as_billing(): void
    {
        $this->actAs();
        AiIntegration::create(['provider' => 'openai', 'enabled' => true, 'api_key' => 'fixture-openai-key', 'revision' => 1,
            'settings' => ['model' => 'gpt-6.1-sol', 'timeout' => 30, 'reasoning_effort' => '', 'organization' => '', 'project' => '']]);
        Http::fake(['api.openai.com/v1/responses' => Http::response(['error' => ['code' => 'insufficient_quota', 'message' => 'quota']], 429)]);
        $this->assertStringContainsString('"code":"billing"', $this->post('/api/v1/ai-chat', [...$this->body(), 'provider' => 'openai'])->streamedContent());
    }
}
