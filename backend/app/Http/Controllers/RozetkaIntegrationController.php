<?php

namespace App\Http\Controllers;

use App\MarketplaceProm;
use App\Models\MarketplaceAccount;
use App\RozetkaSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RozetkaIntegrationController extends Controller
{
    public function show(RozetkaSettings $settings): JsonResponse
    {
        return response()->json($settings->dto(RozetkaSettings::record()));
    }

    public function save(Request $request, RozetkaSettings $settings): JsonResponse
    {
        $data = $request->validate([
            'username' => ['nullable', 'string', 'max:120', 'required_with:password'],
            'password' => ['nullable', 'string', 'max:255', 'prohibited_if:remove_credentials,true'],
            'remove_credentials' => ['sometimes', 'boolean'],
            'settings' => ['required', 'array:content_language'],
            'settings.content_language' => ['required', Rule::in(RozetkaSettings::LANGUAGES)],
            'revision' => ['required', 'integer', 'min:0'],
        ]);
        $item = DB::transaction(function () use ($data, $request): MarketplaceAccount {
            $item = MarketplaceAccount::lockForUpdate()->find('rozetka') ?? RozetkaSettings::record();
            abort_if((int) $data['revision'] !== (int) $item->revision, 409, 'settings_changed');
            $credentialsChanged = false;
            if ($data['remove_credentials'] ?? false) {
                $item->username = $item->password = null;
                $credentialsChanged = true;
            } else {
                $username = trim((string) ($data['username'] ?? ''));
                $credentialsChanged = $username !== ($item->getRawOriginal('username') ? $item->username : '') || ! empty($data['password']);
                $item->username = $username !== '' ? $username : null;
                if (! empty($data['password'])) {
                    $item->password = $data['password'];
                }
            }
            $item->settings = ['content_language' => $data['settings']['content_language']];
            $item->revision++;
            $item->status = 'not_tested';
            $item->checks = null;
            $item->checked_at = null;
            $item->save();
            MarketplaceProm::audit($request->user()->id, 'marketplace_account_saved', ['provider' => 'rozetka', 'credentials_changed' => $credentialsChanged]);

            return $item;
        });

        return response()->json($settings->dto($item));
    }

    public function test(RozetkaSettings $settings): JsonResponse
    {
        $item = MarketplaceAccount::find('rozetka');
        if (! $item?->getRawOriginal('username') || ! $item->getRawOriginal('password')) {
            throw ValidationException::withMessages(['password' => 'credentials_required']);
        }
        $result = $settings->test($item);
        $updated = MarketplaceAccount::whereKey('rozetka')->where('revision', $item->revision)->update([
            'status' => $result['status'], 'checks' => json_encode($result['checks']), 'checked_at' => now(),
        ]);
        abort_unless($updated, 409, 'settings_changed');

        return response()->json($settings->dto($item->refresh()));
    }
}
