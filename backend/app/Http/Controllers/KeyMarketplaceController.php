<?php

namespace App\Http\Controllers;

use App\KeyMarketplace;
use App\MarketplaceProm;
use App\Models\MarketplaceAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Root settings for EVA and Kasta, mirroring the Rozetka controller. The route limits {provider} to these two. */
class KeyMarketplaceController extends Controller
{
    public function show(string $provider): JsonResponse
    {
        $settings = KeyMarketplace::for($provider);

        return response()->json($settings->dto($settings->record()));
    }

    public function save(Request $request, string $provider): JsonResponse
    {
        $settings = KeyMarketplace::for($provider);
        $data = $request->validate([
            'username' => $settings->usesUsername() ? ['nullable', 'string', 'max:120', 'required_with:secret'] : ['prohibited'],
            'secret' => ['nullable', 'string', 'max:4096', 'prohibited_if:remove_credentials,true'],
            'remove_credentials' => ['sometimes', 'boolean'],
            'revision' => ['required', 'integer', 'min:0'],
        ]);
        $item = DB::transaction(function () use ($data, $request, $settings, $provider): MarketplaceAccount {
            $item = MarketplaceAccount::lockForUpdate()->find($provider) ?? $settings->record();
            abort_if((int) $data['revision'] !== (int) $item->revision, 409, 'settings_changed');
            if ($data['remove_credentials'] ?? false) {
                $item->username = $item->password = null;
                $credentialsChanged = true;
            } else {
                $credentialsChanged = ! empty($data['secret']);
                if ($settings->usesUsername()) {
                    $username = trim((string) ($data['username'] ?? ''));
                    $credentialsChanged = $credentialsChanged || $username !== ($item->getRawOriginal('username') ? $item->username : '');
                    $item->username = $username !== '' ? $username : null;
                }
                if (! empty($data['secret'])) {
                    $item->password = trim($data['secret']);
                }
            }
            $item->settings = null;
            $item->revision++;
            $item->status = 'not_tested';
            $item->checks = null;
            $item->checked_at = null;
            $item->save();
            MarketplaceProm::audit($request->user()->id, 'marketplace_account_saved', ['provider' => $provider, 'credentials_changed' => $credentialsChanged]);

            return $item;
        });

        return response()->json($settings->dto($item));
    }

    public function test(string $provider): JsonResponse
    {
        $settings = KeyMarketplace::for($provider);
        $item = MarketplaceAccount::find($provider);
        if (! $item || ! $settings->configured($item)) {
            throw ValidationException::withMessages(['secret' => 'credentials_required']);
        }
        $result = $settings->test($item);
        $updated = MarketplaceAccount::whereKey($provider)->where('revision', $item->revision)->update([
            'status' => $result['status'], 'checks' => json_encode($result['checks']), 'checked_at' => now(),
        ]);
        abort_unless($updated, 409, 'settings_changed');

        return response()->json($settings->dto($item->refresh()));
    }
}
