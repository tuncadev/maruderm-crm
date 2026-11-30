<?php

namespace App\Providers;

use App\CrmDeployment;
use App\Models\User;
use App\RoleName;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        CrmDeployment::boot();

        Password::defaults(fn () => Password::min(8)->letters()->mixedCase()->symbols());

        RateLimiter::for('staff-login', fn (Request $request) => [
            Limit::perMinute(30)->by('ip:'.$request->ip()),
            Limit::perMinute(5)->by('identity:'.$request->ip().':'.hash('sha256', strtolower(trim((string) $request->input('identity'))))),
        ]);

        $permissions = array_unique(array_merge(...array_map(fn (RoleName $role) => $role->permissions(), RoleName::cases())));
        foreach ($permissions as $permission) {
            Gate::define($permission, fn (User $user): bool => $user->hasPermission($permission));
        }
    }
}
