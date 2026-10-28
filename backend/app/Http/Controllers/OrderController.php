<?php

namespace App\Http\Controllers;

use App\RoleName;
use App\WooCommerceOrders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

class OrderController extends Controller
{
    public function index(Request $request, WooCommerceOrders $orders): JsonResponse
    {
        $this->authorizeReader($request);
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(WooCommerceOrders::STATUSES)],
        ]);
        try {
            return response()->json($orders->listing($filters));
        } catch (Throwable) {
            return response()->json(['code' => 'orders_unavailable'], 503);
        }
    }

    public function show(Request $request, int $orderId, WooCommerceOrders $orders): JsonResponse
    {
        $this->authorizeReader($request);
        try {
            $order = $orders->find($orderId);
        } catch (Throwable) {
            return response()->json(['code' => 'orders_unavailable'], 503);
        }

        return $order ? response()->json($order) : response()->json(['code' => 'order_not_found'], 404);
    }

    private function authorizeReader(Request $request): void
    {
        // Initial commerce integration is for Root and Administrator only.
        // Specialist data/field boundaries need a separately approved definition.
        abort_unless($request->user()->isRootAccount() || $request->user()->hasRole(RoleName::Administrator), 403);
    }
}
