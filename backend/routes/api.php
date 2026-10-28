<?php

use App\Http\Controllers\BrandingController;
use Illuminate\Support\Facades\Route;

// Stateless setup check only; no user data, database access or external integrations.
Route::get('/v1/health', fn () => response()->json([
    'status' => 'ok',
    'service' => 'maruderm-crm',
]));

Route::get('/v1/branding', BrandingController::class);
