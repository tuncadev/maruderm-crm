<?php

namespace App;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SingletonRoot
{
    public function claim(User $user): void
    {
        $user->refresh();
        if ($user->status !== 'active' || $user->blocked_at || $user->trashed()) {
            throw ValidationException::withMessages(['account' => 'root_protected']);
        }
        $existing = DB::table('root_accounts')->where('slot', 'root')->lockForUpdate()->first();
        if ($existing) {
            if ($existing->user_id !== $user->id) {
                throw ValidationException::withMessages(['account' => 'root_exists']);
            }

            return;
        }
        try {
            DB::table('root_accounts')->insert(['slot' => 'root', 'user_id' => $user->id]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['account' => 'root_exists']);
        }
    }
}
