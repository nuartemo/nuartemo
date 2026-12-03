<?php

namespace App\Enums;

enum ReservationStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case CheckedOut = 'checked_out';
    case Returned = 'returned';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendente',
            self::Approved => 'Aprovada',
            self::Rejected => 'Rejeitada',
            self::CheckedOut => 'Em uso',
            self::Returned => 'Devolvida',
            self::Cancelled => 'Cancelada',
            self::Expired => 'Expirada',
        };
    }

    /**
     * Estados que ocupam a sala. Pedidos pendentes não bloqueiam horário.
     *
     * @return list<self>
     */
    public static function occupying(): array
    {
        return [self::Approved, self::CheckedOut];
    }

    /**
     * @return list<string>
     */
    public static function occupyingValues(): array
    {
        return array_map(fn (self $status): string => $status->value, self::occupying());
    }
}
