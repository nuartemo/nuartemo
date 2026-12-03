<?php

namespace App\Policies;

use App\Models\Reservation;
use App\Models\User;

class ReservationPolicy
{
    /**
     * A listagem é sempre filtrada pelo escopo do usuário no controller.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasActiveAccess();
    }

    public function view(User $user, Reservation $reservation): bool
    {
        return $user->isStaff() || ($user->hasActiveAccess() && $reservation->user_id === $user->id);
    }

    public function create(User $user): bool
    {
        return $user->hasActiveAccess();
    }

    /**
     * Retirada imediata ou cadastro em nome de outra pessoa.
     */
    public function operate(User $user): bool
    {
        return $user->isStaff();
    }

    public function approve(User $user, Reservation $reservation): bool
    {
        return $user->isStaff();
    }

    public function reject(User $user, Reservation $reservation): bool
    {
        return $user->isStaff();
    }

    public function checkout(User $user, Reservation $reservation): bool
    {
        return $user->isStaff();
    }

    public function returnKey(User $user, Reservation $reservation): bool
    {
        return $user->isStaff();
    }

    public function update(User $user, Reservation $reservation): bool
    {
        return $this->ownsOrOperates($user, $reservation);
    }

    public function cancel(User $user, Reservation $reservation): bool
    {
        return $this->ownsOrOperates($user, $reservation);
    }

    private function ownsOrOperates(User $user, Reservation $reservation): bool
    {
        return $user->isStaff() || ($user->hasActiveAccess() && $reservation->user_id === $user->id);
    }
}
