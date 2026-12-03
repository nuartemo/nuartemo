<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\User;
use App\Policies\UserPolicy;

/**
 * Permissões resumidas entregues ao painel. O backend continua decidindo cada
 * requisição pelas Policies; esta lista só orienta a interface.
 */
final class Permissions
{
    /**
     * @return list<string>
     */
    public static function for(User $user): array
    {
        if (! $user->hasActiveAccess()) {
            return [];
        }

        $permissions = ['overview', 'keys', 'requestReservations'];

        if ($user->isStaff()) {
            array_push($permissions, 'movements', 'operate', 'approveReservations');
        }

        if ($user->isManager()) {
            array_push($permissions, 'manageKeys', 'manageTeam', 'manageSettings');
        }

        return $permissions;
    }

    /**
     * @return list<string>
     */
    public static function assignableRoles(User $user): array
    {
        return array_map(fn (Role $role): string => $role->value, UserPolicy::assignableBy($user));
    }
}
