<?php

namespace App;

class AiReasoning
{
    /** Reviewed official provider documentation, 2026-10-29. Unknown models use provider defaults. */
    public static function levels(string $provider, string $model): array
    {
        $model = preg_replace('/-(?:\d{4}-\d{2}-\d{2}|\d{8}|latest)$/', '', $model);
        $standard = ['low', 'medium', 'high'];

        return match ($provider) {
            'openai' => match ($model) {
                'gpt-6-astra', 'gpt-6.1-sol' => [...$standard, 'xhigh', 'max'],
                'gpt-6.1-terra', 'gpt-6-sol', 'gpt-6-luna', 'gpt-5.6', 'gpt-5.6-sol' => ['none', ...$standard, 'xhigh', 'max'],
                'gpt-5.5', 'gpt-5.4', 'gpt-5.2' => ['none', ...$standard, 'xhigh'],
                'gpt-5.1' => ['none', ...$standard],
                'gpt-5', 'gpt-5-mini', 'gpt-5-nano' => ['minimal', ...$standard],
                default => [],
            },
            'anthropic' => match ($model) {
                'claude-fable-5-1', 'claude-mythos-5-1', 'claude-fable-5', 'claude-mythos-5', 'claude-mythos-preview',
                'claude-opus-5-5', 'claude-opus-5', 'claude-opus-4-8', 'claude-opus-4-7',
                'claude-sonnet-5-5', 'claude-sonnet-5', 'claude-haiku-5-5' => [...$standard, 'xhigh', 'max'],
                'claude-opus-4-6', 'claude-sonnet-4-6' => [...$standard, 'max'],
                'claude-opus-4-5' => $standard,
                default => [],
            },
            'gemini' => match ($model) {
                'gemini-4-argon', 'gemini-3.8-flash', 'gemini-3.1-pro-preview',
                'gemini-2.5-pro', 'gemini-2.5-flash', 'gemini-2.5-flash-lite' => $standard,
                'gemini-3.6-flash', 'gemini-3.5-flash-lite', 'gemini-3-flash-preview', 'gemini-robotics-er-2-preview' => ['minimal', ...$standard],
                'gemini-3.1-flash-lite-image' => ['minimal', 'high'],
                'gemini-3-pro-preview' => ['low', 'high'],
                default => [],
            },
            default => [],
        };
    }
}
