<?php

namespace App\Http\Controllers;

use App\MarketplaceProm;
use App\Models\ServiceIntegration;
use App\ServiceIntegrationSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Root settings for delivery, fiscal and communications providers. An empty secret keeps the saved one; text fields and
 * switches are replaced as sent. The route limits {provider} to ServiceIntegrationSettings::PROVIDERS.
 */
class ServiceIntegrationController extends Controller
{
    public function show(string $provider): JsonResponse
    {
        $settings = ServiceIntegrationSettings::for($provider);

        return response()->json($settings->dto($settings->record()));
    }

    public function save(Request $request, string $provider): JsonResponse
    {
        $settings = ServiceIntegrationSettings::for($provider);
        $rules = ['credentials' => ['sometimes', 'array:'.implode(',', array_keys($settings->fields()))],
            'remove_credentials' => ['sometimes', 'boolean'], 'revision' => ['required', 'integer', 'min:0']];
        foreach ($settings->fields() as $key => $field) {
            $rules["credentials.$key"] = $field['type'] === 'toggle' ? ['sometimes', 'boolean'] : ['sometimes', 'nullable', 'string', 'max:'.($field['type'] === 'secret' ? 4096 : 200)];
        }
        $data = $request->validate($rules);
        $item = DB::transaction(function () use ($data, $request, $settings, $provider): ServiceIntegration {
            $item = ServiceIntegration::lockForUpdate()->find($provider) ?? $settings->record();
            abort_if((int) $data['revision'] !== (int) $item->revision, 409, 'settings_changed');
            $values = $settings->credentials($item);
            if ($data['remove_credentials'] ?? false) {
                $values = [];
            } else {
                foreach ($settings->fields() as $key => $field) {
                    if (! array_key_exists($key, $data['credentials'] ?? [])) {
                        continue;
                    }
                    $value = $data['credentials'][$key];
                    if ($field['type'] === 'toggle') {
                        $values[$key] = (bool) $value;
                    } elseif ($field['type'] === 'secret') {
                        if (trim((string) $value) !== '') {
                            $values[$key] = trim((string) $value);
                        }
                    } else {
                        $values[$key] = trim((string) $value);
                    }
                }
            }
            $values = array_filter($values, fn ($value): bool => $value !== '' && $value !== null);
            $item->credentials = $values === [] ? null : $values;
            $item->revision++;
            $item->status = 'not_tested';
            $item->checks = null;
            $item->checked_at = null;
            $item->save();
            MarketplaceProm::audit($request->user()->id, 'service_integration_saved', ['provider' => $provider, 'fields' => array_keys($data['credentials'] ?? []),
                'removed' => (bool) ($data['remove_credentials'] ?? false)]);

            return $item;
        });

        return response()->json($settings->dto($item));
    }

    public function test(string $provider): JsonResponse
    {
        $settings = ServiceIntegrationSettings::for($provider);
        $item = ServiceIntegration::find($provider);
        if (! $item || ! $settings->configured($item)) {
            throw ValidationException::withMessages(['credentials' => 'credentials_required']);
        }
        $result = $settings->test($settings->credentials($item));
        $updated = ServiceIntegration::whereKey($provider)->where('revision', $item->revision)->update([
            'status' => $result['status'], 'checks' => json_encode($result['checks']), 'checked_at' => now(),
        ]);
        abort_unless($updated, 409, 'settings_changed');

        return response()->json($settings->dto($item->refresh()));
    }
}
