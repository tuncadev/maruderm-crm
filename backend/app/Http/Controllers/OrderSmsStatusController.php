<?php

namespace App\Http\Controllers;

use App\OrderSmsStatus;
use App\RoleName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrderSmsStatusController extends Controller
{
    public function __invoke(Request $request, OrderSmsStatus $status): JsonResponse
    {
        abort_unless($request->user()->isRootAccount() || $request->user()->hasRole(RoleName::Administrator), 403);
        $data = $request->validate([
            'orders' => ['required', 'array', 'min:1', 'max:3'],
            'orders.*' => ['required', 'array:source,id,account'],
            'orders.*.source' => ['required', Rule::in(['woocommerce', 'prom', 'rozetka', 'kasta', 'eva'])],
            'orders.*.id' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/'],
            'orders.*.account' => ['sometimes', 'integer', 'min:1'],
        ]);

        return response()->json(['items' => $status->inspect($data['orders'])]);
    }
}
