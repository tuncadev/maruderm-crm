<?php

namespace App;

use App\Models\AiIntegration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Shared agent loop for provider chat clients: ask the model, run any file tools it requests, send the results back
 * until it answers. Emitted events are ['type' => 'delta'|'tool'|'done'|'error', ...]; provider bodies are never
 * forwarded because they can echo credentials or prompts.
 */
abstract class AiChatClient
{
    private const BASE_PROMPT = 'You are the AI assistant inside the Maruderm CRM staff workspace. Reply in the language the user writes in.';

    private const MAX_ROUNDS = 25;

    abstract protected function provider(): string;

    /**
     * @param  array<string, mixed>  $settings
     * @param  list<array{role: string, content: string}>  $messages
     * @param  list<array{name: string, description: string, schema: array<string, mixed>}>  $tools
     * @return array{0: string, 1: array<string, string>, 2: array<string, mixed>} endpoint, headers, body
     */
    abstract protected function request(AiIntegration $integration, array $settings, string $system, array $messages, array $tools): array;

    /**
     * @param  array<string, mixed>  $response
     * @return array{text: string, calls: list<array{id: string, name: string, input: array<string, mixed>}>, stop: string}
     */
    abstract protected function parse(array $response): array;

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, mixed>  $response
     * @param  list<array{id: string, output: string, ok: bool}>  $results
     * @return array<string, mixed>
     */
    abstract protected function continueWith(array $body, array $response, array $results): array;

    /** @param array<string, mixed> $error */
    abstract protected function errorCode(int $status, array $error): string;

    /** @param list<array{role: string, content: string}> $messages */
    public function stream(AiIntegration $integration, array $messages, callable $emit, ?AiWorkspace $workspace = null, ?int $actorId = null): void
    {
        $settings = $integration->settings;
        $model = (string) $settings['model'];
        $system = self::BASE_PROMPT.($workspace ? "\n\n".$workspace->prompt() : '');
        if (! empty($settings['apply_instructions']) && trim((string) ($settings['instructions'] ?? '')) !== '') {
            $system .= "\n\n".trim((string) $settings['instructions']);
        }
        [$endpoint, $headers, $body] = $this->request($integration, $settings, $system, $messages, $workspace?->definitions() ?? []);

        try {
            for ($round = 0; $round < self::MAX_ROUNDS; $round++) {
                $response = Http::withHeaders($headers)->acceptJson()->connectTimeout(5)
                    ->withOptions(['allow_redirects' => false])->timeout(max(120, (int) ($settings['timeout'] ?? 30)))
                    ->post($endpoint, $body);
                if (! $response->successful()) {
                    $this->reportError($model, $response->status(), $response->json('error'), $emit);

                    return;
                }
                $json = (array) $response->json();
                $turn = $this->parse($json);
                if ($turn['text'] !== '') {
                    $emit(['type' => 'delta', 'text' => ($round > 0 ? "\n\n" : '').$turn['text']]);
                }
                if ($turn['calls'] === [] || $workspace === null) {
                    $emit(['type' => 'done', 'stop' => $turn['stop']]);

                    return;
                }
                $results = [];
                foreach ($turn['calls'] as $call) {
                    $result = $workspace->run($call['name'], $call['input']);
                    $emit(['type' => 'tool', 'name' => $call['name'], 'path' => mb_substr($result['path'], 0, 200), 'ok' => $result['ok']]);
                    if ($result['changed'] && $actorId !== null) {
                        DB::table('staff_events')->insert(['actor_id' => $actorId, 'user_id' => $actorId, 'action' => 'ai_file_changed',
                            'metadata' => json_encode(['provider' => $this->provider(), 'tool' => $call['name'], 'path' => mb_substr($result['path'], 0, 300)]),
                            'created_at' => now()]);
                    }
                    $results[] = ['id' => $call['id'], 'output' => $result['output'], 'ok' => $result['ok']];
                }
                $body = $this->continueWith($body, $json, $results);
            }
            $emit(['type' => 'error', 'code' => 'tool_limit']);
        } catch (Throwable $exception) {
            Log::warning('ai_chat_connection_error', ['provider' => $this->provider(), 'model' => $model, 'exception' => $exception::class]);
            $emit(['type' => 'error', 'code' => 'unavailable']);
        }
    }

    private function reportError(string $model, int $status, mixed $error, callable $emit): void
    {
        // Only the provider's error type and message: never the key, headers or conversation (owner request 2026-10-30).
        $error = is_array($error) ? $error : [];
        Log::warning('ai_chat_provider_error', ['provider' => $this->provider(), 'model' => $model, 'status' => $status,
            'type' => is_string($error['type'] ?? null) ? $error['type'] : null,
            'code' => is_string($error['code'] ?? null) ? $error['code'] : null,
            'message' => is_string($error['message'] ?? null) ? mb_substr($error['message'], 0, 300) : null]);
        $emit(['type' => 'error', 'code' => $this->errorCode($status, $error)]);
    }
}
