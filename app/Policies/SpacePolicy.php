<?php

namespace App\Policies;

use App\Models\Space;
use App\Models\User;

class SpacePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasActiveAccess();
    }

    public function view(User $user, Space $space): bool
    {
        return $user->hasActiveAccess();
    }

    public function create(User $user): bool
    {
        return $user->isManager();
    }

    public function update(User $user, Space $space): bool
    {
        return $user->isManager();
    }

    public function archive(User $user, Space $space): bool
    {
        return $user->isManager();
    }
}
