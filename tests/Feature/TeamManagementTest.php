<?php

namespace Tests\Feature;

use App\Enums\AccessStatus;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeamManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_me_returns_identity_and_permissions_by_role(): void
    {
        $expected = [
            'estudante' => ['overview', 'keys', 'requestReservations'],
            'bolsista' => ['overview', 'keys', 'requestReservations', 'movements', 'operate', 'approveReservations'],
            'supervisor' => ['overview', 'keys', 'requestReservations', 'movements', 'operate', 'approveReservations', 'manageKeys', 'manageTeam', 'manageSettings'],
        ];

        foreach ($expected as $role => $permissions) {
            $user = User::factory()->role(Role::from($role))->create();

            $this->actingAs($user)->getJson('/api/v1/me')
                ->assertOk()
                ->assertJsonPath('data.role', $role)
                ->assertJsonPath('data.permissions', $permissions)
                ->assertJsonMissingPath('data.email');
        }
    }

    public function test_only_managers_list_users_with_search_and_filters(): void
    {
        $supervisor = User::factory()->supervisor()->create(['name' => 'Sara']);
        User::factory()->bolsista()->create(['name' => 'Bruno', 'suap_identifier' => '2024001']);
        User::factory()->create(['name' => 'Bia']);

        $this->actingAs(User::factory()->bolsista()->create())->getJson('/api/v1/users')->assertForbidden();

        $this->actingAs($supervisor)->getJson('/api/v1/users?q=2024001')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Bruno');
        $this->actingAs($supervisor)->getJson('/api/v1/users?role=estudante')->assertJsonCount(1, 'data');
    }

    public function test_supervisor_manages_only_students_and_bolsistas(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $student = User::factory()->create();
        $otherSupervisor = User::factory()->supervisor()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($supervisor)->patchJson("/api/v1/users/{$student->id}/role", ['role' => 'bolsista'])
            ->assertOk()->assertJsonPath('data.role', 'bolsista');
        $this->actingAs($supervisor)->patchJson("/api/v1/users/{$student->id}/role", ['role' => 'supervisor'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Seu perfil não tem permissão para esta operação.');
        $this->actingAs($supervisor)->patchJson("/api/v1/users/{$otherSupervisor->id}/role", ['role' => 'estudante'])->assertForbidden();
        $this->actingAs($supervisor)->patchJson("/api/v1/users/{$admin->id}/access", ['status' => 'suspended'])->assertForbidden();
        $this->actingAs($supervisor)->patchJson("/api/v1/users/{$supervisor->id}/role", ['role' => 'admin'])->assertForbidden();

        $this->assertSame(Role::Supervisor, $otherSupervisor->refresh()->role);
        $this->assertSame(AccessStatus::Active, $admin->refresh()->access_status);
    }

    public function test_bolsistas_and_students_cannot_change_roles_or_promote_themselves(): void
    {
        $bolsista = User::factory()->bolsista()->create();
        $student = User::factory()->create();

        $this->actingAs($bolsista)->patchJson("/api/v1/users/{$student->id}/role", ['role' => 'bolsista'])->assertForbidden();
        $this->actingAs($bolsista)->patchJson("/api/v1/users/{$bolsista->id}/role", ['role' => 'admin'])->assertForbidden();
        $this->actingAs($student)->patchJson("/api/v1/users/{$student->id}/role", ['role' => 'admin'])->assertForbidden();

        $this->assertSame(Role::Bolsista, $bolsista->refresh()->role);
    }

    public function test_admin_manages_everyone_but_the_last_active_admin_is_kept(): void
    {
        $admin = User::factory()->admin()->create();
        $supervisor = User::factory()->supervisor()->create();

        $this->actingAs($admin)->patchJson("/api/v1/users/{$supervisor->id}/role", ['role' => 'admin'])->assertOk();
        $this->actingAs($admin)->patchJson("/api/v1/users/{$supervisor->id}/access", ['status' => 'revoked'])->assertOk();

        $this->actingAs($admin)->patchJson("/api/v1/users/{$admin->id}/role", ['role' => 'supervisor'])
            ->assertConflict()
            ->assertJsonPath('message', 'Mantenha pelo menos um administrador ativo.');
        $this->actingAs($admin)->patchJson("/api/v1/users/{$admin->id}/access", ['status' => 'suspended'])->assertForbidden();

        $this->actingAs($admin)->patchJson("/api/v1/users/{$supervisor->id}/access", ['status' => 'active'])->assertOk();
        $this->actingAs($admin)->patchJson("/api/v1/users/{$admin->id}/role", ['role' => 'supervisor'])->assertOk();
    }

    public function test_temporary_and_indefinite_suspension_and_reactivation(): void
    {
        $admin = User::factory()->admin()->create();
        $bolsista = User::factory()->bolsista()->create();

        $this->actingAs($admin)->patchJson("/api/v1/users/{$bolsista->id}/access", ['status' => 'suspended', 'suspended_until' => '2000-01-01T10:00'])
            ->assertUnprocessable();

        $until = now()->addDays(3)->setTimezone('America/Fortaleza')->format('Y-m-d\TH:i');
        $this->actingAs($admin)->patchJson("/api/v1/users/{$bolsista->id}/access", ['status' => 'suspended', 'suspended_until' => $until])
            ->assertOk()
            ->assertJsonPath('data.status', 'suspended')
            ->assertJsonPath('data.suspendedUntil', $until.':00');

        // Cargo e situação são independentes: a suspensão não altera o cargo.
        $this->assertSame(Role::Bolsista, $bolsista->refresh()->role);

        $this->actingAs($admin)->patchJson("/api/v1/users/{$bolsista->id}/access", ['status' => 'suspended'])
            ->assertJsonPath('data.suspendedUntil', null)
            ->assertJsonPath('message', 'Acesso suspenso por tempo indeterminado.');

        $this->actingAs($admin)->patchJson("/api/v1/users/{$bolsista->id}/access", ['status' => 'active'])->assertJsonPath('data.status', 'active');
    }

    public function test_bootstrap_command_assigns_roles_by_suap_identifier(): void
    {
        $this->artisan('usuarios:cargo', ['identificador' => 'adm1', 'cargo' => 'admin', '--nome' => 'Coord'])->assertSuccessful();
        $this->artisan('usuarios:cargo', ['identificador' => 'adm1', 'cargo' => 'chefe'])->assertFailed();

        $this->assertSame(Role::Admin, User::query()->where('suap_identifier', 'ADM1')->sole()->role);
    }
}
