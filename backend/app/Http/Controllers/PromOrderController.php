<?php

namespace App\Http\Controllers;

use App\Models\MarketplaceConnection;
use App\PromOrders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

class PromOrderController extends Controller
{
    public function accounts(): JsonResponse
    {
        return response()->json(['accounts' => MarketplaceConnection::where('provider', 'prom')
            ->whereNotNull('api_key')->orderBy('id')->get()->map(fn (MarketplaceConnection $connection): array => [
                'id' => $connection->id, 'label' => $connection->client_label,
            ])]);
    }

    public function index(Request $request, int $connectionId, PromOrders $orders): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['sometimes', 'integer', Rule::in([10, 20, 50, 100])],
            'search' => ['nullable', 'string', 'max:100'],
            'statuses' => ['sometimes', 'array', 'max:10'],
            'statuses.*' => ['string', 'max:40', 'regex:/^[a-z0-9_-]+$/'],
        ]);
        $connection = $this->connection($connectionId);
        try {
            return response()->json($orders->listing($connection, $filters));
        } catch (Throwable) {
            return response()->json(['code' => 'orders_unavailable'], 503);
        }
    }

    public function show(int $connectionId, int $orderId, PromOrders $orders): JsonResponse
    {
        $connection = $this->connection($connectionId);
        try {
            $order = $orders->find($connection, $orderId);
        } catch (Throwable) {
            return response()->json(['code' => 'orders_unavailable'], 503);
        }

        return $order ? response()->json($order) : response()->json(['code' => 'order_not_found'], 404);
    }

    private function connection(int $id): MarketplaceConnection
    {
        return MarketplaceConnection::where('provider', 'prom')->whereNotNull('api_key')->findOrFail($id);
    }
}
