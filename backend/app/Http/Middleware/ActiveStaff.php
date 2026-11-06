<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ActiveStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        // This deployment has one fixed instance. Caller-supplied tenant selection is never authorization.
        abort_if($request->hasAny(['tenant_id', 'tenant', 'instance_id']) || $request->hasHeader('X-Tenant-ID'), 422, 'tenant_selection_unavailable');
        $user = $request->user();
        if (! $user || ! $user->isStaff() || $request->session()->get('staff_version') !== $user->auth_version) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return response()->json(['code' => 'unauthenticated'], 401);
        }

        return $next($request);
    }
}
