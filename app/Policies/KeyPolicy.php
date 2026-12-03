<?php

namespace App\Policies;

use App\Models\Key;
use App\Models\User;

class KeyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasActiveAccess();
    }

    public function view(User $user, Key $key): bool
    {
        return $user->isStaff() || ($user->hasActiveAccess() && $key->active);
    }

    public function create(User $user): bool
    {
        return $user->isManager();
    }

    public function update(User $user, Key $key): bool
    {
        return $user->isManager();
    }

    public function archive(User $user, Key $key): bool
    {
        return $user->isManager();
    }

    public function block(User $user, Key $key): bool
    {
        return $user->isManager();
    }
}
