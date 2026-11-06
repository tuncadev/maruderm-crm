<?php

use App\Http\Controllers\BrandingController;
use App\Http\Controllers\WooOrderWebhookController;
use Illuminate\Support\Facades\Route;

// Stateless setup check only; no user data, database access or external integrations.
Route::get('/v1/health', fn () => response()->json([
    'status' => 'ok',
    'service' => 'maruderm-crm',
]));

Route::get('/v1/branding', BrandingController::class);

Route::post('/v1/webhooks/woocommerce/orders', WooOrderWebhookController::class)->middleware('throttle:300,1');
