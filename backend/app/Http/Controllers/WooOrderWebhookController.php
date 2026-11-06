<?php

namespace App\Http\Controllers;

use App\Models\CommerceWebhookEvent;
use App\OrderMirror;
use App\WooCommerceClient;
use App\WooOrderSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class WooOrderWebhookController extends Controller
{
    public function __invoke(Request $request, OrderMirror $mirror, WooCommerceClient $client): JsonResponse
    {
        if (! $mirror->enabled() || strlen((string) config('order-sync.webhook_secret')) < 32) {
            return response()->json(['code' => 'webhook_unavailable'], 503);
        }
        // WooCommerce registration ping carries no order and is unsigned. Acknowledge without storing or processing it.
        if ($request->input('webhook_id') && ! $request->input('id') && ! $request->header('X-WC-Webhook-Signature')) {
            return response()->json(['status' => 'ping']);
        }
        $body = $request->getContent();
        if (strlen($body) > 2_000_000) {
            return response()->json(['code' => 'payload_too_large'], 413);
        }
        $expected = base64_encode(hash_hmac('sha256', $body, (string) config('order-sync.webhook_secret'), true));
        if (! hash_equals($expected, (string) $request->header('X-WC-Webhook-Signature'))
            || rtrim((string) $request->header('X-WC-Webhook-Source'), '/') !== rtrim((string) $client->credentials()['url'], '/')) {
            return response()->json(['code' => 'invalid_signature'], 401);
        }
        if (! in_array($request->header('X-WC-Webhook-Topic'), ['order.created', 'order.updated', 'order.deleted', 'order.restored'], true)) {
            return response()->json(['code' => 'unsupported_topic'], 422);
        }
        $data = json_decode($body, true);
        if (! is_array($data) || ! is_int($data['id'] ?? null) || $data['id'] < 1) {
            return response()->json(['code' => 'invalid_order'], 422);
        }
        try {
            OrderMirror::assertDatabase();
            $event = CommerceWebhookEvent::firstOrCreate(['scope' => $mirror->scope(), 'event_key' => hash('sha256', $body)],
                ['external_id' => $data['id'], 'available_at' => now()]);
            // Body is only an authenticated wake-up. Unsigned topic headers never authorize deletion or overwrite data.
            if (! $event->processed_at) {
                dispatch(function (): void {
                    app(WooOrderSync::class)->run(0, 1);
                })->afterResponse();
            }
        } catch (Throwable) {
            return response()->json(['code' => 'webhook_retry'], 503);
        }

        return response()->json(['status' => 'accepted'], 202)->header('Cache-Control', 'no-store');
    }
}
