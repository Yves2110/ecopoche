<?php

namespace App\Policies;

use App\Models\Alerte;
use App\Models\User;

class AlertePolicy
{
    public function update(User $user, Alerte $alerte): bool
    {
        return $user->id === $alerte->user_id;
    }

    public function delete(User $user, Alerte $alerte): bool
    {
        return $user->id === $alerte->user_id;
    }
}
