<?php

namespace App\Http\Controllers;

use App\CustomerDirectory;
use App\RoleName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

/** Read-only customers derived from the orders of every source; nothing is written to the store or marketplaces. */
class CustomerController extends Controller
{
    public function index(Request $request, CustomerDirectory $customers): JsonResponse
    {
        $this->authorizeReader($request);
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['sometimes', 'integer', Rule::in([10, 20, 50, 100])],
            'search' => ['nullable', 'string', 'max:100'],
            'segment' => ['nullable', Rule::in(CustomerDirectory::SEGMENTS)],
            'source' => ['nullable', Rule::in(['woocommerce', 'prom', 'rozetka', 'epicentr', 'eva', 'kasta'])],
            'sort' => ['sometimes', Rule::in(CustomerDirectory::SORTS)],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'currency' => ['sometimes', 'regex:/^[A-Z]{3}$/'],
        ]);
        try {
            return response()->json($customers->listing($filters, $filters['currency'] ?? 'UAH'));
        } catch (Throwable) {
            return response()->json(['code' => 'customers_unavailable'], 503);
        }
    }

    public function show(Request $request, string $customerId, CustomerDirectory $customers): JsonResponse
    {
        $this->authorizeReader($request);
        $currency = $request->validate(['currency' => ['sometimes', 'regex:/^[A-Z]{3}$/']])['currency'] ?? 'UAH';
        try {
            $customer = $customers->find($customerId, $currency);
        } catch (Throwable) {
            return response()->json(['code' => 'customers_unavailable'], 503);
        }

        return $customer ? response()->json($customer) : response()->json(['code' => 'customer_not_found'], 404);
    }

    private function authorizeReader(Request $request): void
    {
        // Same boundary as orders: Root and Administrator only until specialist access is approved.
        abort_unless($request->user()->isRootAccount() || $request->user()->hasRole(RoleName::Administrator), 403);
    }
}
