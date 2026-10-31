<?php

namespace App\Http\Controllers;

use App\MarketplaceProm;
use App\Models\StoreIntegration;
use App\WooCommerceClient;
use App\WooCommerceSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class StoreIntegrationController extends Controller
{
    public function show(WooCommerceSettings $settings): JsonResponse
    {
        return response()->json($settings->dto(WooCommerceSettings::record()));
    }

    public function save(Request $request, WooCommerceSettings $settings): JsonResponse
    {
        // Bank identifiers are compared without spaces and in upper case, as banks print them both ways.
        $request->merge(['bank_accounts' => array_map(fn ($account) => is_array($account) ? array_replace($account, array_map(
            fn ($value) => is_string($value) ? strtoupper(preg_replace('/\s+/', '', $value)) : $value,
            array_intersect_key($account, array_flip(['iban', 'bic', 'country_code'])),
        )) : $account, (array) $request->input('bank_accounts', []))]);
        $data = $request->validate([
            'store_url' => ['nullable', 'string', 'max:255', 'url:https'],
            'consumer_key' => ['nullable', 'string', 'max:128', 'regex:/^ck_[a-f0-9]{20,64}$/'],
            'consumer_secret' => ['nullable', 'string', 'max:128', 'regex:/^cs_[a-f0-9]{20,64}$/'],
            'webhook_secret' => ['nullable', 'string', 'min:16', 'max:255', 'regex:/^[\x21-\x7E]+$/'],
            'bridge_key' => ['nullable', 'string', 'min:32', 'max:255', 'regex:/^[\x21-\x7E]+$/'],
            'remove_credentials' => ['sometimes', 'boolean'],
            'settings' => ['required', 'array'],
            'settings.order_source' => ['nullable', 'string', 'max:60'],
            'settings.api_version' => ['required', Rule::in(['wc/v3'])],
            'settings.low_stock_threshold' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'settings.sync' => ['required', 'array:'.implode(',', WooCommerceSettings::SYNC)],
            'settings.sync.*' => ['boolean'],
            'settings.webhooks' => ['required', 'array:'.implode(',', WooCommerceSettings::WEBHOOKS)],
            'settings.webhooks.*' => ['boolean'],
            'settings.payment_methods' => ['present', 'array', 'max:40'],
            'settings.payment_methods.*' => [Rule::in(WooCommerceSettings::PAYMENT_TYPES)],
            'settings.delivery_methods' => ['present', 'array', 'max:60'],
            'settings.delivery_methods.*' => [Rule::in(WooCommerceSettings::DELIVERY_TYPES)],
            'bank_accounts' => ['present', 'array', 'max:10'],
            'bank_accounts.*' => ['array:'.implode(',', WooCommerceSettings::BANK_FIELDS)],
            'bank_accounts.*.account_name' => ['required', 'string', 'max:160'],
            'bank_accounts.*.bank_name' => ['nullable', 'string', 'max:160'],
            'bank_accounts.*.account_number' => ['nullable', 'string', 'max:64'],
            'bank_accounts.*.iban' => ['nullable', 'string', 'max:34', 'regex:/^[A-Z]{2}[0-9]{2}[A-Z0-9]{10,30}$/'],
            'bank_accounts.*.bic' => ['nullable', 'string', 'max:11', 'regex:/^[A-Z0-9]{8,11}$/'],
            'bank_accounts.*.country_code' => ['nullable', 'string', 'size:2', 'regex:/^[A-Z]{2}$/'],
            'revision' => ['required', 'integer', 'min:0'],
        ]);
        foreach (['payment_methods', 'delivery_methods'] as $map) {
            foreach (array_keys($data['settings'][$map]) as $gateway) {
                if (! preg_match('/^[a-z0-9_:-]{1,80}$/', (string) $gateway)) {
                    throw ValidationException::withMessages(['settings.'.$map => 'invalid_method']);
                }
            }
        }
        $item = DB::transaction(function () use ($data, $request): StoreIntegration {
            $item = StoreIntegration::lockForUpdate()->find('woocommerce') ?? WooCommerceSettings::record();
            abort_if((int) $data['revision'] !== (int) $item->revision, 409, 'settings_changed');
            $connectionChanged = ($data['store_url'] ?? null) !== $item->store_url;
            $item->store_url = $data['store_url'] ?? null;
            if ($data['remove_credentials'] ?? false) {
                $item->consumer_key = $item->consumer_secret = $item->webhook_secret = $item->bridge_key = null;
                $connectionChanged = true;
            }
            foreach (['consumer_key', 'consumer_secret', 'webhook_secret', 'bridge_key'] as $secret) {
                if (! empty($data[$secret])) {
                    $item->{$secret} = $data[$secret];
                    $connectionChanged = true;
                }
            }
            $item->settings = $data['settings'];
            $item->bank_accounts = array_map(fn (array $account) => array_replace(array_fill_keys(WooCommerceSettings::BANK_FIELDS, ''), array_map(fn ($value) => trim((string) $value), $account)), $data['bank_accounts']);
            $item->revision++;
            if ($connectionChanged) {
                $item->status = 'not_tested';
                $item->checks = null;
                $item->checked_at = null;
            }
            $item->save();
            MarketplaceProm::audit($request->user()->id, 'store_connection_saved', ['provider' => 'woocommerce', 'credentials_changed' => $connectionChanged]);

            return $item;
        });

        return response()->json($settings->dto($item));
    }

    public function test(WooCommerceSettings $settings): JsonResponse
    {
        $item = WooCommerceSettings::record();
        $result = $settings->test();
        if (! $item->exists) {
            $item->save();
        }
        $updated = StoreIntegration::whereKey('woocommerce')->where('revision', $item->revision)->update([
            'status' => $result['status'], 'checks' => json_encode($result['checks']), 'checked_at' => now(),
        ]);
        abort_unless($updated, 409, 'settings_changed');

        return response()->json($settings->dto($item->refresh()));
    }

    public function options(WooCommerceSettings $settings, WooCommerceClient $client): JsonResponse
    {
        if (! WooCommerceClient::validUrl($client->credentials()['url'])) {
            return response()->json(['code' => 'store_not_configured'], 422);
        }
        try {
            return response()->json($settings->storeOptions());
        } catch (Throwable) {
            return response()->json(['code' => 'store_unavailable'], 503);
        }
    }
}
