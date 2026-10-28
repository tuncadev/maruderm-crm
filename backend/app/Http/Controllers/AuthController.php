<?php

namespace App\Http\Controllers;

use App\Http\Resources\StaffUserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'identity' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
            'remember' => ['sometimes', 'boolean'],
        ]);
        $identity = strtolower(trim($data['identity']));
        $field = str_contains($identity, '@') ? 'email' : 'username';
        if (! Auth::attempt([$field => $identity, 'password' => $data['password'], 'status' => 'active', 'blocked_at' => null, 'password_setup_required' => false], $data['remember'] ?? false)) {
            return response()->json(['code' => 'invalid_credentials'], 401);
        }
        $user = $request->user();
        if (! $user->isStaff()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return response()->json(['code' => 'invalid_credentials'], 401);
        }
        $request->session()->regenerate();
        $request->session()->put('staff_version', $user->auth_version);
        $user->forceFill(['last_login_at' => now()])->save();

        return response()->json($this->profile($user));
    }

    public function current(Request $request): JsonResponse
    {
        return response()->json($this->profile($request->user()));
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['ok' => true]);
    }

    /** @return array<string, mixed> */
    private function profile(User $user): array
    {
        return (new StaffUserResource($user))->resolve();
    }
}
