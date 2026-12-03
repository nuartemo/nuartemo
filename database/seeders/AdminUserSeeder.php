<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Cria o primeiro administrador. O acesso é sempre pelo SUAP, então o vínculo
 * é feito pelo identificador SUAP (matrícula), não por senha local.
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $identifier = strtoupper(trim((string) env('ADMIN_SUAP_IDENTIFIER')));

        if (! preg_match('/\A[A-Z0-9]{1,64}\z/', $identifier)) {
            throw new RuntimeException('Defina ADMIN_SUAP_IDENTIFIER com a matrícula SUAP do primeiro administrador.');
        }

        User::query()->updateOrCreate(
            ['suap_identifier' => $identifier],
            ['name' => env('ADMIN_NAME', 'Administrador'), 'role' => Role::Admin],
        );
    }
}
