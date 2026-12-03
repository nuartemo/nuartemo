<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Key;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InitialSeedersTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_initial_admins_and_keys_idempotently(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $admin = User::query()->where('suap_identifier', '20241024010003')->sole();
        $this->assertSame('Arthur Vieira', $admin->name);
        $this->assertSame(Role::Admin, $admin->role);
        $this->assertTrue($admin->hasActiveAccess());

        $this->assertSame(['chave 200', 'Chave do lab de música'], Key::query()->orderBy('id')->pluck('name')->all());
        $this->assertSame(2, Key::query()->where('active', true)->count());
    }
}
