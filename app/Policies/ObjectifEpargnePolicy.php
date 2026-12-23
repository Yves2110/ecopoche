<?php

namespace App\Policies;

use App\Models\ObjectifEpargne;
use App\Models\User;

class ObjectifEpargnePolicy
{
    public function update(User $user, ObjectifEpargne $objectif): bool
    {
        return $user->id === $objectif->user_id;
    }

    public function delete(User $user, ObjectifEpargne $objectif): bool
    {
        return $user->id === $objectif->user_id;
    }
}
