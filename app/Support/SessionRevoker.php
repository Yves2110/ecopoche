<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SessionRevoker
{
    public static function revoke(User $user, bool $keepCurrent = false): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();

        if (config('session.driver') !== 'database') {
            return;
        }

        $query = DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->id);

        if ($keepCurrent && session()->isStarted()) {
            $query->where('id', '!=', session()->getId());
        }

        $query->delete();
    }
}
