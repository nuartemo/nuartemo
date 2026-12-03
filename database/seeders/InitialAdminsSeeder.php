<?php

namespace Database\Seeders;

use App\Enums\AccessStatus;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Administradores iniciais do NUARTE, vinculados pela matrícula SUAP.
 * Idempotente: rodar de novo só reafirma cargo e acesso ativo.
 */
class InitialAdminsSeeder extends Seeder
{
    /**
     * @var list<array{name: string, suap_identifier: string}>
     */
    private const ADMINS = [
        ['name' => 'Arthur Vieira', 'suap_identifier' => '20241024010003'],
    ];

    public function run(): void
    {
        foreach (self::ADMINS as $admin) {
            User::query()->updateOrCreate(
                ['suap_identifier' => $admin['suap_identifier']],
                ['name' => $admin['name'], 'role' => Role::Admin, 'access_status' => AccessStatus::Active, 'suspended_until' => null],
            );
        }
    }
}
