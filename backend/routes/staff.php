<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\TeamController;
use App\Http\Middleware\ActiveStaff;
use Illuminate\Support\Facades\Route;

// Included by web.php so session cookies and Laravel request-forgery protection apply.
Route::prefix('api/v1')->group(function (): void {
    Route::get('auth/csrf', fn () => response()->noContent());
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:staff-login');
    Route::post('auth/logout', [AuthController::class, 'logout'])->middleware('auth');
    Route::middleware(['auth', ActiveStaff::class])->group(function (): void {
        Route::get('auth/user', [AuthController::class, 'current']);
        Route::get('my-teams', [TeamController::class, 'mine'])->middleware('can:users.view');
        Route::middleware('can:root.access')->group(function (): void {
            Route::get('teams', [TeamController::class, 'index']);
            Route::get('teams/{team:slug}', [TeamController::class, 'show']);
        });
    });
});
