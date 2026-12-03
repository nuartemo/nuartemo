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

    public function test_reseeding_on_deploy_keeps_panel_changes(): void
    {
        $student = User::factory()->create(['suap_identifier' => '20241024010003']);
        $this->seed(DatabaseSeeder::class);
        $this->assertSame(Role::Admin, $student->refresh()->role);

        $student->update(['access_status' => 'suspended']);
        Key::query()->where('code', '200')->update(['name' => 'Sala 200', 'active' => false]);

        $this->seed(DatabaseSeeder::class);

        $this->assertSame('suspended', $student->refresh()->access_status->value);
        $this->assertDatabaseHas('keys', ['code' => '200', 'name' => 'Sala 200', 'active' => false]);
    }
}
