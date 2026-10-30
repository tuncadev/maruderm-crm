<?php

namespace App;

use App\Models\AiIntegration;

/** Replies through the OpenAI Responses API without storing conversations at OpenAI. */
class OpenAiChat extends AiChatClient
{
    protected function provider(): string
    {
        return 'openai';
    }

    protected function request(AiIntegration $integration, array $settings, string $system, array $messages, array $tools): array
    {
        $model = (string) $settings['model'];
        $body = ['model' => $model, 'instructions' => $system, 'input' => $messages, 'max_output_tokens' => 16000, 'store' => false];
        if ($tools !== []) {
            $body['tools'] = array_map(fn (array $tool) => ['type' => 'function', 'name' => $tool['name'],
                'description' => $tool['description'], 'parameters' => $tool['schema'], 'strict' => false], $tools);
        }
        if (! empty($settings['reasoning_effort'])) {
            $body['reasoning'] = ['effort' => $settings['reasoning_effort']];
        }
        // Without server storage, reasoning items must travel back encrypted between tool rounds.
        if (AiReasoning::levels('openai', $model) !== []) {
            $body['include'] = ['reasoning.encrypted_content'];
        }
        $headers = ['Authorization' => 'Bearer '.$integration->api_key];
        foreach (['organization' => 'OpenAI-Organization', 'project' => 'OpenAI-Project'] as $field => $header) {
            if (! empty($settings[$field])) {
                $headers[$header] = $settings[$field];
            }
        }

        return ['https://api.openai.com/v1/responses', $headers, $body];
    }

    protected function parse(array $response): array
    {
        $text = [];
        $calls = [];
        $stop = 'end_turn';
        foreach ($response['output'] ?? [] as $item) {
            if (($item['type'] ?? '') === 'message') {
                foreach ($item['content'] ?? [] as $part) {
                    if (($part['type'] ?? '') === 'output_text') {
                        $text[] = (string) $part['text'];
                    } elseif (($part['type'] ?? '') === 'refusal') {
                        $text[] = (string) $part['refusal'];
                        $stop = 'refusal';
                    }
                }
            } elseif (($item['type'] ?? '') === 'function_call') {
                $input = json_decode((string) ($item['arguments'] ?? '{}'), true);
                $calls[] = ['id' => (string) $item['call_id'], 'name' => (string) $item['name'], 'input' => is_array($input) ? $input : []];
            }
        }
        if (($response['status'] ?? '') === 'incomplete' && ($response['incomplete_details']['reason'] ?? null) === 'max_output_tokens') {
            $stop = 'max_tokens';
        }

        return ['text' => trim(implode("\n\n", $text)), 'calls' => $calls, 'stop' => $stop];
    }

    protected function continueWith(array $body, array $response, array $results): array
    {
        $body['input'] = [...$body['input'], ...($response['output'] ?? []), ...array_map(fn (array $result) => [
            'type' => 'function_call_output', 'call_id' => $result['id'], 'output' => $result['output'],
        ], $results)];

        return $body;
    }

    protected function errorCode(int $status, array $error): string
    {
        if ($status === 429 && ($error['code'] ?? null) === 'insufficient_quota') {
            return 'billing';
        }

        return match ($status) {
            401, 403 => 'rejected', 429 => 'rate_limited', 400, 404 => 'invalid_request', default => 'unavailable',
        };
    }
}
