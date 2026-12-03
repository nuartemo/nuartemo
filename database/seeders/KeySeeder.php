<?php

namespace Database\Seeders;

use App\Models\Key;
use Illuminate\Database\Seeder;

/**
 * Chaves iniciais. O código é o identificador único; rodar de novo
 * atualiza nome e descrição sem duplicar.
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
            Key::query()->updateOrCreate(
                ['code' => $key['code']],
                ['name' => $key['name'], 'description' => $key['description'], 'active' => true],
            );
        }
    }
}
