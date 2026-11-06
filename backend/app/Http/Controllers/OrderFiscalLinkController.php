<?php

namespace App\Http\Controllers;

use App\CheckboxReceipts;
use App\MarketplaceProm;
use App\Models\OrderFiscalLink;
use App\OrderFiscalisation;
use App\RoleName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;
use Throwable;

/**
 * Owner request 2026-11-01: attach a Checkbox receipt by hand to an order the automatic match missed. The receipt is
 * read from Checkbox to confirm it exists; the link is CRM data only and nothing is written to Checkbox or the store.
 */
class OrderFiscalLinkController extends Controller
{
    private const SOURCES = ['woocommerce', 'prom', 'rozetka', 'eva', 'kasta'];

    public function store(Request $request, CheckboxReceipts $receipts): JsonResponse
    {
        $this->authorizeReader($request);
        $data = $this->order($request) + $request->validate(['fiscal_code' => ['required', 'string', 'min:4', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/']]);
        $key = OrderFiscalisation::orderKey($data['source'], $data['order_id'], $data['account'] ?? null);
        $taken = OrderFiscalLink::query()->where('fiscal_code', $data['fiscal_code'])->where('order_key', '!=', $key)->exists();
        if ($taken) {
            return response()->json(['code' => 'receipt_already_linked'], 422);
        }
        try {
            $receipt = $receipts->find($data['fiscal_code']);
        } catch (RuntimeException $e) {
            return response()->json(['code' => $receipts->configured() ? 'checkbox_unavailable' : 'checkbox_not_configured'], $receipts->configured() ? 503 : 409);
        } catch (Throwable) {
            return response()->json(['code' => 'checkbox_unavailable'], 503);
        }
        if (! $receipt) {
            return response()->json(['code' => 'receipt_not_found'], 422);
        }
        OrderFiscalLink::query()->updateOrCreate(['order_key' => $key], ['fiscal_code' => $data['fiscal_code'],
            'receipt_total' => $receipt['total'], 'receipt_date' => $receipt['date'], 'created_by' => $request->user()->id]);

        MarketplaceProm::audit($request->user()->id, 'fiscal_link_saved', ['source' => $data['source']]);

        return response()->json(['fiscal' => 'issued', 'fiscalCode' => $data['fiscal_code'], 'fiscalDate' => $receipt['date']->toIso8601String(), 'fiscalManual' => true, 'fiscalConfidence' => 'confirmed', 'fiscalMatch' => 'manual']);
    }

    public function destroy(Request $request): JsonResponse
    {
        $this->authorizeReader($request);
        $data = $this->order($request);
        OrderFiscalLink::query()->where('order_key', OrderFiscalisation::orderKey($data['source'], $data['order_id'], $data['account'] ?? null))->delete();

        MarketplaceProm::audit($request->user()->id, 'fiscal_link_removed', ['source' => $data['source']]);

        return response()->json(['removed' => true]);
    }

    private function order(Request $request): array
    {
        return $request->validate([
            'source' => ['required', Rule::in(self::SOURCES)],
            'order_id' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'account' => ['nullable', 'integer', 'min:1', 'required_if:source,prom'],
        ]);
    }

    private function authorizeReader(Request $request): void
    {
        // Same audience as the order list: Root and Administrator.
        abort_unless($request->user()->isRootAccount() || $request->user()->hasRole(RoleName::Administrator), 403);
    }
}
