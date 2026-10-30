<?php

namespace App\Http\Controllers;

use App\AiConnectionTest;
use App\AiProviders;
use App\AiReasoning;
use App\Models\AiIntegration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AiIntegrationController extends Controller
{
    public function index(): JsonResponse
    {
        $saved = AiIntegration::all()->keyBy('provider');

        return response()->json(array_map(fn ($id) => AiProviders::present($id, $saved->get($id)), AiProviders::IDS));
    }

    public function show(string $provider): JsonResponse
    {
        AiProviders::definition($provider);

        return response()->json(AiProviders::present($provider, AiIntegration::find($provider)));
    }

    public function update(Request $request, string $provider): JsonResponse
    {
        $definition = AiProviders::definition($provider);
        $model = $request->input('settings.model');
        $reasoningLevels = AiReasoning::levels($provider, is_string($model) ? $model : '');
        $rules = [
            'revision' => ['required', 'integer', 'min:0'],
            'enabled' => ['required', 'boolean'],
            'remove_key' => ['sometimes', 'boolean'],
            'api_key' => ['nullable', 'prohibited_if:remove_key,true', 'string', 'max:4096', 'regex:/^[\x21-\x7E]+$/'],
            'settings' => ['required', 'array:'.implode(',', ['model', 'timeout', 'reasoning_effort', 'instructions', 'apply_instructions', ...$definition['fields']])],
            'settings.reasoning_effort' => ['nullable', 'string', Rule::in(['', ...$reasoningLevels])],
            'settings.model' => ['nullable', 'string', 'max:200', 'regex:/^[a-zA-Z0-9][a-zA-Z0-9._:\/-]*$/'],
            'settings.timeout' => ['required', 'integer', 'min:5', 'max:60'],
            'settings.instructions' => ['nullable', 'string', 'max:8000'],
            'settings.apply_instructions' => ['sometimes', 'boolean'],
        ];
        foreach ($definition['fields'] as $field) {
            $rules['settings.'.$field] = ['nullable', 'string', 'max:128', 'regex:/^[a-zA-Z0-9_-]+$/'];
        }
        $data = $request->validate($rules);
        $result = DB::transaction(function () use ($provider, $data, $request): AiIntegration {
            $integration = AiIntegration::whereKey($provider)->lockForUpdate()->first()
                ?? new AiIntegration(['provider' => $provider, 'revision' => 0]);
            abort_if($data['revision'] !== (int) $integration->revision, 409, 'ai_settings_changed');
            if ($data['remove_key'] ?? false) {
                $integration->api_key = null;
                $data['enabled'] = false;
            } elseif (! empty($data['api_key'])) {
                $integration->api_key = $data['api_key'];
            }
            $settings = array_map(fn ($value) => $value ?? '', [...AiProviders::defaults($provider), ...$data['settings']]);
            $settings['apply_instructions'] = (bool) $settings['apply_instructions'];
            if ($data['enabled'] && (empty($integration->api_key) || $settings['model'] === '')) {
                throw ValidationException::withMessages(['enabled' => 'ai_key_and_model_required']);
            }
            $integration->enabled = $data['enabled'];
            $integration->settings = $settings;
            $integration->revision = ((int) $integration->revision) + 1;
            $integration->test_status = 'untested';
            $integration->last_tested_at = null;
            $integration->save();
            DB::table('staff_events')->insert([
                'actor_id' => $request->user()->id, 'user_id' => $request->user()->id, 'action' => 'ai_integration_updated',
                'metadata' => json_encode(['provider' => $provider, 'enabled' => $integration->enabled,
                    'key_changed' => ! empty($data['api_key']) || ($data['remove_key'] ?? false)]), 'created_at' => now(),
            ]);

            return $integration;
        });

        return response()->json(AiProviders::present($provider, $result));
    }

    public function test(string $provider, AiConnectionTest $tester): JsonResponse
    {
        AiProviders::definition($provider);
        $integration = AiIntegration::find($provider);
        if ($integration === null || $integration->getRawOriginal('api_key') === null) {
            throw ValidationException::withMessages(['api_key' => 'ai_key_required']);
        }
        $result = $tester->run($integration);
        // A test made with an older configuration must never verify a replacement key.
        $updated = AiIntegration::whereKey($provider)->where('revision', $integration->revision)->update([
            'test_status' => $result['status'], 'last_tested_at' => now(),
        ]);
        abort_unless($updated, 409, 'ai_settings_changed');

        return response()->json([...$result, 'integration' => AiProviders::present($provider, $integration->refresh())]);
    }
}
