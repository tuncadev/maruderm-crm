<?php

namespace App;

use App\Models\AiIntegration;
use Illuminate\Support\Facades\Http;
use Throwable;

class AiConnectionTest
{
    /** Authentication-only GET: no prompts, orders, generation or billing checks. */
    public function run(AiIntegration $integration): array
    {
        try {
            $provider = $integration->provider;
            $settings = $integration->settings;
            $request = Http::acceptJson()->connectTimeout(5)->timeout($settings['timeout'] ?? 30)
                ->withOptions(['allow_redirects' => false]);
            $query = [];
            if ($provider === 'gemini') {
                $request = $request->withHeaders(['x-goog-api-key' => $integration->api_key]);
                $query = ['pageSize' => 1000];
            } else {
                $request = $request->withToken($integration->api_key);
                if ($provider === 'openai') {
                    foreach (['organization' => 'OpenAI-Organization', 'project' => 'OpenAI-Project'] as $field => $header) {
                        if (! empty($settings[$field])) {
                            $request = $request->withHeaders([$header => $settings[$field]]);
                        }
                    }
                } else {
                    $request = $request->withHeaders(['anthropic-version' => '2026-10-21']);
                    if (! empty($settings['workspace'])) {
                        $request = $request->withHeaders(['anthropic-workspace-id' => $settings['workspace']]);
                    }
                    $query = ['limit' => 1000];
                }
            }
            $response = $request->get(AiProviders::definition($provider)['endpoint'], $query);
            if (! $response->successful()) {
                return $this->result(match ($response->status()) {
                    401, 403 => 'rejected', 429 => 'rate_limited', default => 'unavailable',
                });
            }
            $data = $response->json($provider === 'gemini' ? 'models' : 'data');
            if (! is_array($data) || ! array_is_list($data)) {
                return $this->result('invalid_response');
            }
            $models = [];
            foreach ($data as $model) {
                $id = $model[$provider === 'gemini' ? 'name' : 'id'] ?? null;
                if (is_string($id) && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._:\/-]{0,199}$/', $id)) {
                    $models[] = $provider === 'gemini' ? preg_replace('/^models\//', '', $id) : $id;
                }
            }
            $models = array_values(array_unique($models));
            sort($models);

            return ['status' => 'verified', 'models' => array_slice($models, 0, 200),
                'modelsLimited' => count($models) > 200 || (bool) $response->json('has_more') || (bool) $response->json('nextPageToken')];
        } catch (Throwable) {
            // Never report HTTP exceptions: they can carry credentials and provider response bodies.
            return $this->result('unavailable');
        }
    }

    private function result(string $status): array
    {
        return ['status' => $status, 'models' => [], 'modelsLimited' => false];
    }
}
