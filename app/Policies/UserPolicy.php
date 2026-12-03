<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/**
 * Hierarquia: estudante < bolsista < supervisor < administrador.
 * Administradores gerenciam todos; supervisores só estudantes e bolsistas.
 */
class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isManager();
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->isManager() || $actor->is($target);
    }

    /**
     * Pode alterar cargo ou acesso da pessoa (o cargo de destino é conferido em assignRole).
     */
    public function manage(User $actor, User $target): bool
    {
        if (! $actor->isManager()) {
            return false;
        }

        if ($actor->role === Role::Admin) {
            return true;
        }

        return ! $actor->is($target) && in_array($target->role, self::assignableBy($actor), true);
    }

    public function assignRole(User $actor, User $target, Role $role): bool
    {
        if (! $this->manage($actor, $target) || ! in_array($role, self::assignableBy($actor), true)) {
            return false;
        }

        // Ninguém aumenta os próprios privilégios.
        return ! $actor->is($target) || $role->rank() <= $actor->role->rank();
    }

    public function changeAccess(User $actor, User $target): bool
    {
        return $this->manage($actor, $target) && ! $actor->is($target);
    }

    /**
     * @return list<Role>
     */
    public static function assignableBy(User $actor): array
    {
        return match (true) {
            ! $actor->isManager() => [],
            $actor->role === Role::Admin => Role::cases(),
            default => [Role::Estudante, Role::Bolsista],
        };
    }
}
