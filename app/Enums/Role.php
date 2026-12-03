<?php

namespace App\Enums;

/**
 * Cargos do NUARTE em ordem crescente de privilégio.
 */
enum Role: string
{
    case Estudante = 'estudante';
    case Bolsista = 'bolsista';
    case Supervisor = 'supervisor';
    case Admin = 'admin';

    public function rank(): int
    {
        return match ($this) {
            self::Estudante => 0,
            self::Bolsista => 1,
            self::Supervisor => 2,
            self::Admin => 3,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Estudante => 'Estudante',
            self::Bolsista => 'Bolsista',
            self::Supervisor => 'Supervisor',
            self::Admin => 'Administrador',
        };
    }

    public function isAtLeast(self $role): bool
    {
        return $this->rank() >= $role->rank();
    }

    /**
     * Equipe que opera chaves: registra entregas, devoluções e decide pedidos.
     */
    public function isStaff(): bool
    {
        return $this->isAtLeast(self::Bolsista);
    }

    /**
     * Cadastra chaves, salas, bloqueios e regras, e gerencia a equipe.
     */
    public function isManager(): bool
    {
        return $this->isAtLeast(self::Supervisor);
    }
}
