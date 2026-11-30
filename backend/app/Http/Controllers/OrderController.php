<?php

namespace App\Http\Controllers;

use App\EvaOrders;
use App\IntegrationHealth;
use App\IntegrationHealthEvidence;
use App\IntegrationStatus;
use App\KastaOrders;
use App\OrderInsights;
use App\OrderMirror;
use App\OrderOverview;
use App\OrderReport;
use App\OrderTable;
use App\PromOrders;
use App\RoleName;
use App\RozetkaOrders;
use App\WebsiteVisits;
use App\WooCommerceOrders;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Throwable;

class OrderController extends Controller
{
    public function index(Request $request, WooCommerceOrders $orders): JsonResponse
    {
        $this->authorizeReader($request);
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['sometimes', 'integer', Rule::in([10, 20, 50, 100])],
            'after' => ['required_with:before', 'string', 'max:40', 'date'],
            'before' => ['required_with:after', 'string', 'max:40', 'date', 'after_or_equal:after'],
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'table' => ['sometimes', 'boolean'],
            'statuses' => ['sometimes', 'array', 'max:40'],
            'statuses.*' => ['string', 'max:40', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'sort' => ['sometimes', Rule::in([...OrderTable::COLUMNS, 'relevance'])],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'columns' => ['sometimes', 'array:'.implode(',', OrderTable::COLUMNS)],
            'columns.*' => ['nullable', 'string', 'max:100'],
        ]);
        try {
            return response()->json(($filters['table'] ?? false) ? app(OrderTable::class)->listing($filters) : $orders->listing($filters));
        } catch (Throwable) {
            return response()->json(['code' => 'orders_unavailable'], 503);
        }
    }

    public function overview(Request $request, OrderOverview $overview): JsonResponse
    {
        $this->authorizeReader($request);
        $today = CarbonImmutable::now('Europe/Kyiv')->toDateString();
        $data = $request->validate([
            'period' => ['sometimes', Rule::in(['week', 'month', 'custom'])],
            'from' => ['exclude_unless:period,custom', 'required', 'date_format:Y-m-d', 'after_or_equal:1970-01-01', 'before_or_equal:'.$today],
            'to' => ['exclude_unless:period,custom', 'required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.$today],
        ]);
        try {
            return response()->json($overview->get($data['period'] ?? 'week', $data['from'] ?? null, $data['to'] ?? null));
        } catch (Throwable) {
            return response()->json(['code' => 'overview_unavailable'], 503);
        }
    }

    /** Extra overview figures (sources, previous period, payments, products, cities, deliveries, stuck orders, heatmap, health). */
    public function insights(Request $request, OrderInsights $insights): JsonResponse
    {
        $this->authorizeReader($request);
        $data = $request->validate([
            'period' => ['sometimes', Rule::in(['week', 'month'])],
            'currency' => ['sometimes', 'regex:/^[A-Z]{3}$/'],
        ]);
        try {
            return response()->json($insights->get($data['period'] ?? 'week', $data['currency'] ?? 'UAH'));
        } catch (Throwable) {
            return response()->json(['code' => 'overview_unavailable'], 503);
        }
    }

    /** Administrator Reports over a date range of up to a year, compared with the range of the same length before it. */
    public function report(Request $request, OrderReport $report, WebsiteVisits $visits): JsonResponse
    {
        $this->authorizeReader($request);
        $today = CarbonImmutable::now('Europe/Kyiv')->toDateString();
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.$today],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.$today],
            'currency' => ['sometimes', 'regex:/^[A-Z]{3}$/'],
        ]);
        if (CarbonImmutable::parse($data['from'])->diffInDays(CarbonImmutable::parse($data['to'])) > 365) {
            return response()->json(['code' => 'range_too_long'], 422);
        }
        try {
            return response()->json([...$report->get($data['from'], $data['to'], $data['currency'] ?? 'UAH'),
                'visits' => $visits->get($data['from'], $data['to'])]);
        } catch (Throwable) {
            return response()->json(['code' => 'report_unavailable'], 503);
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

    public function showProm(Request $request, int $connectionId, int $orderId, PromOrders $orders): JsonResponse
    {
        $this->authorizeReader($request);
        try {
            $order = $orders->find($connectionId, $orderId);
        } catch (Throwable) {
            return response()->json(['code' => 'orders_unavailable'], 503);
        }

        return $order ? response()->json($order) : response()->json(['code' => 'order_not_found'], 404);
    }

    public function showRozetka(Request $request, int $orderId, RozetkaOrders $orders): JsonResponse
    {
        $this->authorizeReader($request);
        try {
            $order = $orders->find($orderId);
        } catch (Throwable) {
            return response()->json(['code' => 'orders_unavailable'], 503);
        }

        return $order ? response()->json($order) : response()->json(['code' => 'order_not_found'], 404);
    }

    public function showEva(Request $request, string $orderId, EvaOrders $orders): JsonResponse
    {
        return $this->marketplaceOrder($request, fn (): ?array => $orders->find($orderId));
    }

    public function showKasta(Request $request, string $orderId, KastaOrders $orders): JsonResponse
    {
        return $this->marketplaceOrder($request, fn (): ?array => $orders->find($orderId));
    }

    private function marketplaceOrder(Request $request, callable $find): JsonResponse
    {
        $this->authorizeReader($request);
        try {
            $order = $find();
        } catch (Throwable $error) {
            // Logged without the order data: the exception class, message and line show what broke.
            Log::warning('Marketplace order detail failed', ['path' => $request->path(), 'error' => $error::class, 'message' => $error->getMessage(), 'at' => basename($error->getFile()).':'.$error->getLine()]);

            return response()->json(['code' => 'orders_unavailable'], 503);
        }

        return $order ? response()->json($order) : response()->json(['code' => 'order_not_found'], 404);
    }

    /** Last stored connection test of every order source, for the sidebar status cards. */
    public function sources(Request $request, IntegrationStatus $status): JsonResponse
    {
        $this->authorizeReader($request);

        return response()->json(['items' => $status->all()]);
    }

    public function woocommercePollingHealth(Request $request, OrderMirror $mirror): JsonResponse
    {
        $this->authorizeReader($request);
        try {
            $enabled = $mirror->enabled();
            $state = $enabled ? $mirror->storedPollingState() : null;
            $maximumAge = (int) config('order-sync.stale_seconds');
            // The request is a local observation, not a heartbeat from an independent monitor.
            $evidence = IntegrationHealthEvidence::fromWooSyncState($enabled, $state, monitorObservedAt: null);
            $receipt = (new IntegrationHealth($maximumAge, $maximumAge, $maximumAge, $maximumAge))
                ->classify($evidence, CarbonImmutable::now('UTC'));

            return response()->json(['scope' => 'woocommerce_polling', ...$receipt]);
        } catch (Throwable) {
            return response()->json(['code' => 'polling_health_unavailable'], 503);
        }
    }

    private function authorizeReader(Request $request): void
    {
        // Initial commerce integration is for Root and Administrator only.
        // Specialist data/field boundaries need a separately approved definition.
        abort_unless($request->user()->isRootAccount() || $request->user()->hasRole(RoleName::Administrator), 403);
    }
}
