<?php

use App\AiProviders;
use App\Http\Controllers\AiChatController;
use App\Http\Controllers\AiIntegrationController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AvatarController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\KeyMarketplaceController;
use App\Http\Controllers\MarketplaceConnectionController;
use App\Http\Controllers\MarketplaceController;
use App\Http\Controllers\MarketplaceResourceController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderFiscalLinkController;
use App\Http\Controllers\OrderSmsStatusController;
use App\Http\Controllers\PasswordLinkController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RozetkaIntegrationController;
use App\Http\Controllers\ServiceIntegrationController;
use App\Http\Controllers\ShippingIntegrationController;
use App\Http\Controllers\StaffRequestController;
use App\Http\Controllers\StoreIntegrationController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\UserManagementController;
use App\Http\Controllers\WebsiteTrackingController;
use App\Http\Middleware\ActiveStaff;
use App\Http\Resources\StaffUserResource;
use App\Models\User;
use App\ServiceIntegrationSettings;
use Illuminate\Support\Facades\Route;

// Included by web.php so session cookies and Laravel request-forgery protection apply.
Route::prefix('api/v1')->group(function (): void {
    Route::post('password/email', [PasswordLinkController::class, 'forgot'])->middleware('throttle:5,1');
    Route::post('password/reset', [PasswordLinkController::class, 'reset'])->middleware('throttle:10,1');
    Route::get('auth/csrf', fn () => response()->noContent());
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:staff-login');
    Route::post('auth/logout', [AuthController::class, 'logout'])->middleware('auth');
    Route::middleware(['auth', ActiveStaff::class])->group(function (): void {
        Route::get('auth/user', [AuthController::class, 'current']);
        Route::middleware('throttle:60,1')->group(function (): void {
            Route::get('task-people', [TaskController::class, 'people']);
            Route::get('tasks', [TaskController::class, 'index']);
            Route::get('tasks/{taskId}', [TaskController::class, 'show'])->whereNumber('taskId');
        });
        Route::middleware('throttle:30,1')->group(function (): void {
            Route::post('tasks', [TaskController::class, 'store']);
            Route::patch('tasks/{taskId}', [TaskController::class, 'update'])->whereNumber('taskId');
            Route::put('tasks/{taskId}/follow', [TaskController::class, 'follow'])->whereNumber('taskId');
            Route::post('tasks/{taskId}/comments', [TaskController::class, 'comment'])->whereNumber('taskId');
        });
        Route::middleware(['can:orders.view', 'throttle:60,1'])->group(function (): void {
            Route::get('orders/sources', [OrderController::class, 'sources']);
            Route::get('orders/sources/woocommerce/polling-health', [OrderController::class, 'woocommercePollingHealth']);
            Route::get('orders/sms-status', OrderSmsStatusController::class)->middleware('throttle:30,1');
            Route::get('orders', [OrderController::class, 'index']);
            Route::get('orders/overview', [OrderController::class, 'overview']);
            Route::get('orders/insights', [OrderController::class, 'insights']);
            Route::get('orders/report', [OrderController::class, 'report']);
            Route::get('website-tracking/report', WebsiteTrackingController::class);
            Route::put('orders/fiscal-link', [OrderFiscalLinkController::class, 'store'])->middleware('throttle:20,1');
            Route::delete('orders/fiscal-link', [OrderFiscalLinkController::class, 'destroy'])->middleware('throttle:20,1');
            Route::get('orders/{orderId}', [OrderController::class, 'show'])->whereNumber('orderId');
            Route::get('orders/rozetka/{orderId}', [OrderController::class, 'showRozetka'])->whereNumber('orderId');
            Route::get('orders/eva/{orderId}', [OrderController::class, 'showEva'])->where('orderId', '[A-Za-z0-9_-]{1,40}');
            Route::get('orders/kasta/{orderId}', [OrderController::class, 'showKasta'])->where('orderId', '[A-Za-z0-9_-]{1,40}');
            Route::get('orders/prom/{connectionId}/{orderId}', [OrderController::class, 'showProm'])->whereNumber(['connectionId', 'orderId']);
        });
        Route::middleware(['can:customers.view', 'throttle:60,1'])->group(function (): void {
            Route::get('customers', [CustomerController::class, 'index']);
            Route::get('customers/{customerId}', [CustomerController::class, 'show'])->where('customerId', '[a-f0-9]{16}');
        });
        Route::middleware(['can:catalog.view', 'throttle:60,1'])->group(function (): void {
            Route::get('products', [ProductController::class, 'index']);
            Route::get('products/stock-alerts', [ProductController::class, 'stockAlerts']);
            Route::get('products/{productId}', [ProductController::class, 'show'])->whereNumber('productId');
        });
        Route::get('my-teams', [TeamController::class, 'mine']);
        Route::put('profile', [ProfileController::class, 'update'])->middleware('throttle:10,1');
        Route::post('profile/avatar', [AvatarController::class, 'store'])->middleware('throttle:10,1');
        Route::delete('profile/avatar', [AvatarController::class, 'destroy']);
        Route::get('users/{user}/avatar', [AvatarController::class, 'show']);
        Route::get('my-requests', [StaffRequestController::class, 'mine']);
        Route::get('request-teams', [StaffRequestController::class, 'teams']);
        Route::post('staff-requests', [StaffRequestController::class, 'store'])->middleware('throttle:10,1');
        Route::middleware('can:root.access')->group(function (): void {
            Route::get('audit-events', [AuditController::class, 'index'])->middleware('throttle:30,1');
            Route::prefix('shipping-integrations/nova-poshta')->group(function (): void {
                Route::get('/', [ShippingIntegrationController::class, 'show']);
                Route::put('/', [ShippingIntegrationController::class, 'save'])->middleware('throttle:20,1');
                Route::post('test', [ShippingIntegrationController::class, 'test'])->middleware('throttle:5,1');
                Route::get('senders', [ShippingIntegrationController::class, 'senders'])->middleware('throttle:10,1');
                Route::get('cities', [ShippingIntegrationController::class, 'cities'])->middleware('throttle:60,1');
                Route::get('warehouses', [ShippingIntegrationController::class, 'warehouses'])->middleware('throttle:60,1');
            });
            Route::prefix('service-integrations/{provider}')->whereIn('provider', array_keys(ServiceIntegrationSettings::PROVIDERS))->group(function (): void {
                Route::get('/', [ServiceIntegrationController::class, 'show']);
                Route::put('/', [ServiceIntegrationController::class, 'save'])->middleware('throttle:20,1');
                Route::post('test', [ServiceIntegrationController::class, 'test'])->middleware('throttle:5,1');
            });
            Route::prefix('marketplace-integrations/rozetka')->group(function (): void {
                Route::get('/', [RozetkaIntegrationController::class, 'show']);
                Route::put('/', [RozetkaIntegrationController::class, 'save'])->middleware('throttle:20,1');
                Route::post('test', [RozetkaIntegrationController::class, 'test'])->middleware('throttle:5,1');
            });
            Route::prefix('marketplace-integrations/{provider}')->whereIn('provider', ['eva', 'kasta'])->group(function (): void {
                Route::get('/', [KeyMarketplaceController::class, 'show']);
                Route::put('/', [KeyMarketplaceController::class, 'save'])->middleware('throttle:20,1');
                Route::post('test', [KeyMarketplaceController::class, 'test'])->middleware('throttle:5,1');
            });
            Route::prefix('marketplace-integrations/prom')->group(function (): void {
                Route::get('/', [MarketplaceController::class, 'show']);
                Route::put('/', [MarketplaceController::class, 'save'])->middleware('throttle:20,1');
                Route::post('check-url', [MarketplaceController::class, 'checkUrl'])->middleware('throttle:10,1');
                Route::get('agent-context', [MarketplaceController::class, 'agentContext']);
                Route::post('connections', [MarketplaceConnectionController::class, 'save'])->middleware('throttle:20,1');
                Route::put('connections/{connectionId}', [MarketplaceConnectionController::class, 'save'])->whereNumber('connectionId')->middleware('throttle:20,1');
                Route::post('connections/{connectionId}/test', [MarketplaceConnectionController::class, 'test'])->whereNumber('connectionId')->middleware('throttle:5,1');
                Route::post('resources', [MarketplaceResourceController::class, 'store'])->middleware('throttle:10,1');
                Route::post('resources/{resourceId}/approve', [MarketplaceResourceController::class, 'approve'])->whereNumber('resourceId')->middleware('throttle:20,1');
                Route::post('resources/{resourceId}/archive', [MarketplaceResourceController::class, 'archive'])->whereNumber('resourceId')->middleware('throttle:20,1');
                Route::get('resources/{resourceId}/download', [MarketplaceResourceController::class, 'download'])->whereNumber('resourceId');
            });
            Route::prefix('store-integrations/woocommerce')->group(function (): void {
                Route::get('/', [StoreIntegrationController::class, 'show']);
                Route::put('/', [StoreIntegrationController::class, 'save'])->middleware('throttle:20,1');
                Route::post('test', [StoreIntegrationController::class, 'test'])->middleware('throttle:5,1');
                Route::get('options', [StoreIntegrationController::class, 'options'])->middleware('throttle:20,1');
            });
            // Root-only while the assistant is tested without role restrictions (owner request 2026-10-30).
            Route::get('ai-chat', [AiChatController::class, 'show']);
            Route::post('ai-chat', [AiChatController::class, 'send'])->middleware('throttle:20,1');
            Route::get('ai-integrations', [AiIntegrationController::class, 'index']);
            Route::get('ai-integrations/{provider}', [AiIntegrationController::class, 'show'])->whereIn('provider', AiProviders::IDS);
            Route::put('ai-integrations/{provider}', [AiIntegrationController::class, 'update'])->whereIn('provider', AiProviders::IDS)->middleware('throttle:20,1');
            Route::post('ai-integrations/{provider}/test', [AiIntegrationController::class, 'test'])->whereIn('provider', AiProviders::IDS)->middleware('throttle:5,1');
            Route::get('teams', [TeamController::class, 'index']);
            Route::get('teams/{team:slug}', [TeamController::class, 'show']);
            Route::get('users', [UserManagementController::class, 'index']);
            Route::get('users/{user}', fn (User $user) => response()->json((new StaffUserResource($user))->resolve()));
            Route::post('users', [UserManagementController::class, 'store']);
            Route::post('users/{user}/password-link', [PasswordLinkController::class, 'send'])->middleware('throttle:10,1');
            Route::put('users/{user}', [UserManagementController::class, 'update']);
            Route::post('users/{userId}/status', [UserManagementController::class, 'status'])->whereNumber('userId');
            Route::get('staff-requests', [StaffRequestController::class, 'index']);
            Route::post('staff-requests/{requestId}/review', [StaffRequestController::class, 'review'])->whereNumber('requestId');
        });
    });
});
