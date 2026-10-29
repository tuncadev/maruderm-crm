<?php

namespace App\Http\Controllers;

use App\MarketplaceProm;
use App\Models\MarketplaceConnection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MarketplaceConnectionController extends Controller
{
    public function save(Request $request, ?int $connectionId = null): JsonResponse
    {
        $data = $request->validate([
            'client_label' => ['required', 'string', 'max:120'], 'seller_id' => ['nullable', 'string', 'max:128', 'regex:/^[a-zA-Z0-9_-]+$/'],
            'api_key' => ['nullable', 'string', 'max:4096', 'regex:/^[\x21-\x7E]+$/', 'prohibited_if:remove_key,true'],
            'remove_key' => ['sometimes', 'boolean'], 'revision' => ['required', 'integer', 'min:0'],
        ]);
        $item = DB::transaction(function () use ($data, $connectionId, $request): MarketplaceConnection {
            $item = $connectionId ? MarketplaceConnection::where('provider', 'prom')->lockForUpdate()->findOrFail($connectionId)
                : new MarketplaceConnection(['provider' => 'prom', 'revision' => 0]);
            abort_if((int) $data['revision'] !== (int) $item->revision, 409, 'settings_changed');
            $item->client_label = $data['client_label'];
            $item->seller_id = $data['seller_id'] ?? null;
            if ($data['remove_key'] ?? false) {
                $item->api_key = null;
            } elseif (! empty($data['api_key'])) {
                $item->api_key = $data['api_key'];
            }
            $item->revision++;
            $item->status = 'not_tested';
            $item->checks = null;
            $item->checked_at = null;
            $item->save();
            MarketplaceProm::audit($request->user()->id, 'market_connection_saved', ['provider' => 'prom', 'connection_id' => $item->id, 'key_changed' => ! empty($data['api_key']) || ($data['remove_key'] ?? false)]);

            return $item;
        });

        return response()->json(MarketplaceProm::connection($item));
    }

    public function test(int $connectionId, MarketplaceProm $prom): JsonResponse
    {
        $item = MarketplaceConnection::where('provider', 'prom')->findOrFail($connectionId);
        if (! $item->getRawOriginal('api_key')) {
            throw ValidationException::withMessages(['api_key' => 'key_required']);
        }
        $result = $prom->test($item);
        $updated = MarketplaceConnection::whereKey($item->id)->where('revision', $item->revision)->update([
            'status' => $result['status'], 'checks' => json_encode($result['checks']), 'checked_at' => now(),
        ]);
        abort_unless($updated, 409, 'settings_changed');

        return response()->json(MarketplaceProm::connection($item->refresh()));
    }
}
