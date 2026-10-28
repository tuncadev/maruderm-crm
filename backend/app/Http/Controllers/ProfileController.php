<?php

namespace App\Http\Controllers;

use App\Http\Resources\StaffUserResource;
use App\ManageStaffUsers;
use App\StaffUserInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProfileController extends Controller
{
    public function update(Request $request, StaffUserInput $input, ManageStaffUsers $manager): JsonResponse
    {
        $data = $input->validate($request, $request->user(), profile: true);
        $user = DB::transaction(function () use ($request, $data, $manager) {
            $user = $request->user()->newQuery()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $user->fill(Arr::only($data, ['name', 'username', 'email', 'phone', 'locale', 'timezone']));
            if (! empty($data['password'])) {
                $user->password = $data['password'];
            }
            if ($user->isDirty(['username', 'email', 'password'])) {
                $user->auth_version++;
                $user->remember_token = Str::random(60);
                $request->session()->regenerate(true);
                $request->session()->regenerateToken();
                if ($user->isDirty('email')) {
                    $user->email_verified_at = null;
                }
            }
            $user->save();
            $request->session()->put('staff_version', $user->auth_version);
            $manager->event($user, $user, 'profile_updated', ['password_changed' => ! empty($data['password'])]);

            return $user;
        });
        Auth::guard()->setUser($user);

        return response()->json((new StaffUserResource($user))->resolve());
    }
}
