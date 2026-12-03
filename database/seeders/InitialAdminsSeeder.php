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
    public function run(): void
    {
        foreach (config('services.suap.initial_admins') as $identifier => $name) {
            User::query()->updateOrCreate(
                ['suap_identifier' => (string) $identifier],
                ['name' => $name, 'role' => Role::Admin],
            );
        }
    }
}
