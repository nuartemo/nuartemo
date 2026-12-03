<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Administradores iniciais do NUARTE, vinculados pela matrícula SUAP.
 * Roda a cada deploy: cria a conta ou garante o cargo de administrador
 * (inclusive se a pessoa já entrou antes como estudante), sem mexer na
 * situação de acesso definida pelo painel.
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
                ['name' => $admin['name'], 'role' => Role::Admin],
            );
        }
    }
}
