<?php

namespace Database\Seeders;

use App\Models\Key;
use Illuminate\Database\Seeder;

/**
 * Chaves iniciais. Roda a cada deploy: só cria as que ainda não existem
 * (pelo código), sem sobrescrever edições nem reativar chaves arquivadas.
 */
class KeySeeder extends Seeder
{
    /**
     * @var list<array{code: string, name: string, description: string|null}>
     */
    private const KEYS = [
        ['code' => '200', 'name' => 'chave 200', 'description' => null],
        ['code' => 'LAB-MUSICA', 'name' => 'Chave do lab de música', 'description' => 'Laboratório de música.'],
    ];

    public function run(): void
    {
        foreach (self::KEYS as $key) {
            Key::query()->firstOrCreate(
                ['code' => $key['code']],
                ['name' => $key['name'], 'description' => $key['description'], 'active' => true],
            );
        }
    }
}
