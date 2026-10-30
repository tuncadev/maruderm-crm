<?php

namespace App\Http\Controllers;

use App\MarketplaceProm;
use App\Models\ShippingIntegration;
use App\NovaPoshtaSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class ShippingIntegrationController extends Controller
{
    public function show(NovaPoshtaSettings $settings): JsonResponse
    {
        return response()->json($settings->dto(NovaPoshtaSettings::record()));
    }

    public function save(Request $request, NovaPoshtaSettings $settings): JsonResponse
    {
        $ref = ['nullable', 'string', 'regex:'.NovaPoshtaSettings::REF];
        $text = ['nullable', 'string', 'max:255'];
        $data = $request->validate([
            'api_key' => ['nullable', 'string', 'regex:/^[a-f0-9]{32}$/i', 'prohibited_if:remove_key,true'],
            'remove_key' => ['sometimes', 'boolean'],
            'settings' => ['required', 'array:sender,shipment'],
            'settings.sender' => ['required', 'array:'.implode(',', array_keys(NovaPoshtaSettings::defaults()['sender']))],
            'settings.sender.counterparty_ref' => $ref, 'settings.sender.contact_ref' => $ref,
            'settings.sender.city_ref' => $ref, 'settings.sender.warehouse_ref' => $ref,
            'settings.sender.counterparty_name' => $text, 'settings.sender.contact_name' => $text,
            'settings.sender.city_name' => $text, 'settings.sender.warehouse_name' => $text,
            'settings.sender.warehouse_number' => ['nullable', 'string', 'max:10', 'regex:/^\d+$/'],
            'settings.sender.phone' => ['nullable', 'string', 'regex:/^380\d{9}$/'],
            'settings.shipment' => ['required', 'array:'.implode(',', array_keys(NovaPoshtaSettings::defaults()['shipment']))],
            'settings.shipment.payer' => ['required', Rule::in(NovaPoshtaSettings::PAYERS)],
            'settings.shipment.cod_payer' => ['required', Rule::in(NovaPoshtaSettings::PAYERS)],
            'settings.shipment.cargo_type' => ['required', Rule::in(NovaPoshtaSettings::CARGO_TYPES)],
            'settings.shipment.payment_method' => ['required', Rule::in(NovaPoshtaSettings::PAYMENT_METHODS)],
            'settings.shipment.weight' => ['required', 'numeric', 'min:0.1', 'max:1000'],
            'settings.shipment.length' => ['required', 'integer', 'min:0', 'max:300'],
            'settings.shipment.width' => ['required', 'integer', 'min:0', 'max:300'],
            'settings.shipment.height' => ['required', 'integer', 'min:0', 'max:300'],
            'settings.shipment.description' => ['nullable', 'string', 'max:100'],
            'revision' => ['required', 'integer', 'min:0'],
        ]);
        $item = DB::transaction(function () use ($data, $request): ShippingIntegration {
            $item = ShippingIntegration::lockForUpdate()->find('nova_poshta') ?? NovaPoshtaSettings::record();
            abort_if((int) $data['revision'] !== (int) $item->revision, 409, 'settings_changed');
            $keyChanged = false;
            if ($data['remove_key'] ?? false) {
                $item->api_key = null;
                $keyChanged = true;
            } elseif (! empty($data['api_key'])) {
                $item->api_key = strtolower($data['api_key']);
                $keyChanged = true;
            }
            $settings = $data['settings'];
            $settings['sender'] = array_map(fn ($value) => trim((string) $value), $settings['sender']);
            $settings['shipment']['weight'] = (float) $settings['shipment']['weight'];
            foreach (['length', 'width', 'height'] as $size) {
                $settings['shipment'][$size] = (int) $settings['shipment'][$size];
            }
            $settings['shipment']['description'] = trim((string) ($settings['shipment']['description'] ?? ''));
            $item->settings = $settings;
            $item->revision++;
            $item->status = 'not_tested';
            $item->checks = null;
            $item->checked_at = null;
            $item->save();
            MarketplaceProm::audit($request->user()->id, 'shipping_connection_saved', ['provider' => 'nova_poshta', 'key_changed' => $keyChanged]);

            return $item;
        });

        return response()->json($settings->dto($item));
    }

    public function test(NovaPoshtaSettings $settings): JsonResponse
    {
        $item = $this->configured();
        $result = $settings->test($item);
        $updated = ShippingIntegration::whereKey('nova_poshta')->where('revision', $item->revision)->update([
            'status' => $result['status'], 'checks' => json_encode($result['checks']), 'checked_at' => now(),
        ]);
        abort_unless($updated, 409, 'settings_changed');

        return response()->json($settings->dto($item->refresh()));
    }

    public function senders(NovaPoshtaSettings $settings): JsonResponse
    {
        return $this->lookup(fn () => ['senders' => $settings->senders($this->configured())]);
    }

    public function cities(Request $request, NovaPoshtaSettings $settings): JsonResponse
    {
        $data = $request->validate(['search' => ['required', 'string', 'min:2', 'max:60']]);

        return $this->lookup(fn () => ['cities' => $settings->cities($this->configured(), $data['search'])]);
    }

    public function warehouses(Request $request, NovaPoshtaSettings $settings): JsonResponse
    {
        $data = $request->validate([
            'city_ref' => ['required', 'string', 'regex:'.NovaPoshtaSettings::REF],
            'search' => ['nullable', 'string', 'max:60'],
        ]);

        return $this->lookup(fn () => ['warehouses' => $settings->warehouses($this->configured(), $data['city_ref'], $data['search'] ?? '')]);
    }

    private function configured(): ShippingIntegration
    {
        $item = ShippingIntegration::find('nova_poshta');
        if (! $item?->getRawOriginal('api_key')) {
            throw ValidationException::withMessages(['api_key' => 'key_required']);
        }

        return $item;
    }

    private function lookup(callable $read): JsonResponse
    {
        try {
            return response()->json($read());
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable) {
            return response()->json(['code' => 'carrier_unavailable'], 503);
        }
    }
}
