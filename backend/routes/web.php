<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

require __DIR__.'/staff.php';

Route::get('/', function () {
    if (is_file(public_path('index.html'))) {
        return response()->file(public_path('index.html'), ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    return response()->json(['service' => 'maruderm-crm', 'status' => 'ok']);
});

Route::fallback(function (Request $request) {
    if ($request->is('api', 'api/*')) {
        return response()->json(['message' => 'Not found.'], 404);
    }

    if (in_array($request->method(), ['GET', 'HEAD'], true) && is_file(public_path('index.html'))) {
        return response()->file(public_path('index.html'), ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    abort(404);
});
