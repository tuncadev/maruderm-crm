<?php

namespace App\Http\Controllers;

use App\RoleName;
use App\WooCommerceCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

class ProductController extends Controller
{
    public function index(Request $request, WooCommerceCatalog $catalog): JsonResponse
    {
        $this->authorizeReader($request);
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:10000'],
            'per_page' => ['sometimes', 'integer', Rule::in([10, 20, 50, 100])],
            'search' => ['nullable', 'string', 'max:100'],
            'stock_status' => ['nullable', Rule::in(['instock', 'outofstock', 'onbackorder'])],
            'type' => ['nullable', Rule::in(['simple', 'variable', 'grouped', 'external'])],
        ]);
        try {
            return response()->json($catalog->listing($filters));
        } catch (Throwable) {
            return response()->json(['code' => 'products_unavailable'], 503);
        }
    }

    /** Products that are out of stock, on backorder, or at five units or fewer. */
    public function lowStock(Request $request, WooCommerceCatalog $catalog): JsonResponse
    {
        $this->authorizeReader($request);
        try {
            return response()->json(['products' => $catalog->lowStock()]);
        } catch (Throwable) {
            return response()->json(['code' => 'catalog_unavailable'], 503);
        }
    }

    public function show(Request $request, int $productId, WooCommerceCatalog $catalog): JsonResponse
    {
        $this->authorizeReader($request);
        try {
            $product = $catalog->find($productId);
        } catch (Throwable) {
            return response()->json(['code' => 'products_unavailable'], 503);
        }

        return $product ? response()->json($product) : response()->json(['code' => 'product_not_found'], 404);
    }

    private function authorizeReader(Request $request): void
    {
        // Same initial boundary as orders: Root and Administrator only.
        abort_unless($request->user()->isRootAccount() || $request->user()->hasRole(RoleName::Administrator), 403);
    }
}
