<?php

namespace App\Enums;

/**
 * Situação de acesso, independente do cargo.
 */
enum AccessStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Revoked = 'revoked';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Ativo',
            self::Suspended => 'Suspenso',
            self::Revoked => 'Desativado',
        };
    }
}
