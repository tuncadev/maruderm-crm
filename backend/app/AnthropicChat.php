<?php

namespace App;

use App\Models\AiIntegration;

class AnthropicChat extends AiChatClient
{
    /** Models that accept the server-side refusal fallback ("default" routing). */
    private const FALLBACK_MODELS = ['claude-fable-5-1', 'claude-opus-5-5', 'claude-opus-5', 'claude-sonnet-5-5'];

    protected function provider(): string
    {
        return 'anthropic';
    }

    protected function request(AiIntegration $integration, array $settings, string $system, array $messages, array $tools): array
    {
        $model = (string) $settings['model'];
        $body = ['model' => $model, 'max_tokens' => 16000, 'system' => $system, 'messages' => $messages];
        if ($tools !== []) {
            $body['tools'] = array_map(fn (array $tool) => ['name' => $tool['name'], 'description' => $tool['description'], 'input_schema' => $tool['schema']], $tools);
        }
        if (! empty($settings['reasoning_effort'])) {
            $body['output_config'] = ['effort' => $settings['reasoning_effort']];
        }
        $headers = ['x-api-key' => $integration->api_key, 'anthropic-version' => '2026-10-21'];
        if (! empty($settings['workspace'])) {
            $headers['anthropic-workspace-id'] = $settings['workspace'];
        }
        if (in_array($model, self::FALLBACK_MODELS, true)) {
            $headers['anthropic-beta'] = 'server-side-fallback-2026-07-01';
            $body['fallbacks'] = 'default';
        }

        return ['https://api.anthropic.com/v1/messages', $headers, $body];
    }

    protected function parse(array $response): array
    {
        $text = [];
        $calls = [];
        foreach ($response['content'] ?? [] as $block) {
            if (($block['type'] ?? '') === 'text') {
                $text[] = (string) $block['text'];
            } elseif (($block['type'] ?? '') === 'tool_use') {
                $calls[] = ['id' => (string) $block['id'], 'name' => (string) $block['name'], 'input' => (array) ($block['input'] ?? [])];
            }
        }

        return ['text' => trim(implode("\n\n", $text)), 'calls' => $calls, 'stop' => (string) ($response['stop_reason'] ?? 'end_turn')];
    }

    protected function continueWith(array $body, array $response, array $results): array
    {
        // The assistant content goes back unchanged so thinking blocks stay valid.
        $body['messages'][] = ['role' => 'assistant', 'content' => $response['content']];
        $body['messages'][] = ['role' => 'user', 'content' => array_map(fn (array $result) => [
            'type' => 'tool_result', 'tool_use_id' => $result['id'], 'content' => $result['output'], 'is_error' => ! $result['ok'],
        ], $results)];

        return $body;
    }

    protected function errorCode(int $status, array $error): string
    {
        if ($status === 400 && str_contains(strtolower((string) ($error['message'] ?? '')), 'credit balance')) {
            return 'billing';
        }

        return match ($status) {
            401, 403 => 'rejected', 429, 529 => 'rate_limited', 400, 404 => 'invalid_request', default => 'unavailable',
        };
    }
}
