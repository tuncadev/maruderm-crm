<?php

namespace App\Http\Middleware;

use App\RoleName;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ActiveStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || $user->status !== 'active' || (! $user->hasRole(RoleName::Root) && ! $user->hasRole(RoleName::Administrator))) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return response()->json(['code' => 'unauthenticated'], 401);
        }

        return $next($request);
    }
}
