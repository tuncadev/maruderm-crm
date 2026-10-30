<?php

namespace App;

use App\Models\AiIntegration;
use Illuminate\Contracts\Encryption\DecryptException;

class AiProviders
{
    public const IDS = ['openai', 'anthropic', 'gemini'];

    public static function definition(string $provider): array
    {
        abort_unless(in_array($provider, self::IDS, true), 404);

        return match ($provider) {
            'openai' => ['name' => 'OpenAI', 'endpoint' => 'https://api.openai.com/v1/models', 'fields' => ['organization', 'project'], 'keyUrl' => 'https://platform.openai.com/api-keys', 'docsUrl' => 'https://developers.openai.com/api/reference/overview'],
            'anthropic' => ['name' => 'Anthropic (Claude)', 'endpoint' => 'https://api.anthropic.com/v1/models', 'fields' => ['workspace'], 'keyUrl' => 'https://platform.claude.com/settings/keys', 'docsUrl' => 'https://platform.claude.com/docs/en/api/models/list'],
            'gemini' => ['name' => 'Google Gemini', 'endpoint' => 'https://generativelanguage.googleapis.com/v1beta/models', 'fields' => [], 'keyUrl' => 'https://aistudio.google.com/api-keys', 'docsUrl' => 'https://ai.google.dev/gemini-api/docs/api-key'],
        };
    }

    public static function defaults(string $provider): array
    {
        // Instructions are saved now and applied to chat only once Root switches them on.
        return ['model' => '', 'timeout' => 30, 'reasoning_effort' => '', 'instructions' => '', 'apply_instructions' => false, ...array_fill_keys(self::definition($provider)['fields'], '')];
    }

    public static function present(string $provider, ?AiIntegration $integration): array
    {
        return [
            'provider' => $provider, ...self::definition($provider),
            'enabled' => (bool) $integration?->enabled,
            'hasKey' => $integration !== null && $integration->getRawOriginal('api_key') !== null,
            'keyPreview' => self::keyPreview($integration),
            'settings' => [...self::defaults($provider), ...($integration?->settings ?? [])],
            'reasoningLevels' => AiReasoning::levels($provider, $integration?->settings['model'] ?? ''),
            'testStatus' => $integration?->test_status ?? 'untested',
            'lastTestedAt' => $integration?->last_tested_at?->toIso8601String(),
            'revision' => $integration?->revision ?? 0,
        ];
    }

    private static function keyPreview(?AiIntegration $integration): ?string
    {
        try {
            $key = $integration?->api_key;
            if (! is_string($key) || $key === '') {
                return null;
            }

            // Short credentials must not become fully visible through overlapping ends.
            return strlen($key) > 6 ? substr($key, 0, 3).'••••••••'.substr($key, -3) : '••••••••';
        } catch (DecryptException) {
            return null;
        }
    }
}
