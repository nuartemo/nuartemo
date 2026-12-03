<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Models\Key;
use App\Models\Reservation;
use App\Models\Space;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KeyPanelCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_receive_401_from_the_api(): void
    {
        $this->getJson('/api/v1/keys')->assertUnauthorized();
        $this->postJson('/api/v1/keys', [])->assertUnauthorized();
    }

    public function test_only_supervisors_and_admins_register_spaces_and_keys(): void
    {
        foreach ([User::factory()->create(), User::factory()->bolsista()->create()] as $user) {
            $this->actingAs($user)->postJson('/api/v1/spaces', ['name' => 'Sala', 'block' => 'A', 'room' => '1'])->assertForbidden();
            $this->actingAs($user)->postJson('/api/v1/keys', $this->keyPayload())->assertForbidden();
        }

        $this->assertDatabaseCount('spaces', 0);
        $this->assertDatabaseCount('keys', 0);

        foreach ([User::factory()->supervisor()->create(), User::factory()->admin()->create()] as $index => $user) {
            $this->actingAs($user)
                ->postJson('/api/v1/keys', $this->keyPayload(['code' => "CH-{$index}", 'new_space' => ['name' => 'Ateliê', 'block' => 'B', 'room' => "B{$index}"]]))
                ->assertCreated()
                ->assertJsonPath('data.code', "CH-{$index}")
                ->assertJsonPath('data.active', true);
        }

        $this->assertDatabaseCount('spaces', 2);
    }

    public function test_space_validation_rejects_duplicates_and_supports_search(): void
    {
        $manager = User::factory()->supervisor()->create();

        $this->actingAs($manager)->postJson('/api/v1/spaces', ['name' => 'Ateliê', 'block' => 'B', 'room' => '12'])->assertCreated();
        $this->actingAs($manager)->postJson('/api/v1/spaces', ['name' => ' Ateliê ', 'block' => 'B', 'room' => '12'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Já existe uma sala']);
        $this->actingAs($manager)->postJson('/api/v1/spaces', ['name' => '', 'block' => '', 'room' => ''])
            ->assertJsonValidationErrors('name');
        $this->actingAs($manager)->postJson('/api/v1/spaces', ['name' => 'Auditório', 'block' => 'A', 'room' => ''])->assertCreated();

        $this->actingAs(User::factory()->create())->getJson('/api/v1/spaces?q=Audit')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Auditório');
    }

    public function test_key_codes_are_unique_and_several_copies_can_share_a_space(): void
    {
        $manager = User::factory()->admin()->create();
        $space = Space::query()->create(['name' => 'Sala de música', 'block' => 'C', 'room' => '3']);

        $this->actingAs($manager)->postJson('/api/v1/keys', $this->keyPayload(['code' => 'MUS-1', 'space_id' => $space->id]))->assertCreated();
        $this->actingAs($manager)->postJson('/api/v1/keys', $this->keyPayload(['code' => 'MUS-2', 'space_id' => $space->id]))->assertCreated();
        $this->actingAs($manager)->postJson('/api/v1/keys', $this->keyPayload(['code' => 'MUS-1']))
            ->assertJsonValidationErrors(['code' => 'Já existe uma chave com este código.']);
        $this->actingAs($manager)->postJson('/api/v1/keys', $this->keyPayload(['code' => 'X', 'space_id' => 999]))
            ->assertJsonValidationErrors('space_id');
        $this->actingAs($manager)->postJson('/api/v1/keys', $this->keyPayload(['code' => 'Y', 'rules' => ['weekdays' => [], 'windows' => [], 'maxDurationMinutes' => null, 'allowedMemberIds' => []]]))
            ->assertJsonValidationErrors('rules.weekdays');

        $this->assertSame(2, $space->keys()->count());
    }

    public function test_managers_edit_and_block_keys(): void
    {
        $manager = User::factory()->supervisor()->create();
        $key = Key::query()->create(['code' => 'K1', 'name' => 'Sala 1']);

        $this->actingAs($manager)->patchJson("/api/v1/keys/{$key->id}", $this->keyPayload(['code' => 'K1', 'name' => 'Sala 1 (nova)']))
            ->assertOk()
            ->assertJsonPath('data.name', 'Sala 1 (nova)');

        $this->actingAs($manager)->putJson("/api/v1/keys/{$key->id}/block", ['block' => ['kind' => 'permanent', 'reason' => 'Fechadura quebrada']])
            ->assertOk()
            ->assertJsonPath('data.block.kind', 'permanent');

        $this->actingAs(User::factory()->bolsista()->create())
            ->putJson("/api/v1/keys/{$key->id}/block", ['block' => null])
            ->assertForbidden();

        $this->actingAs($manager)->putJson("/api/v1/keys/{$key->id}/block", ['block' => null])
            ->assertOk()
            ->assertJsonPath('data.block', null);
    }

    public function test_archiving_preserves_history_and_is_blocked_by_open_or_future_use(): void
    {
        $manager = User::factory()->admin()->create();
        $student = User::factory()->create();
        $key = Key::query()->create(['code' => 'K1', 'name' => 'Sala 1']);

        $open = $this->reservation($key, $student, ReservationStatus::CheckedOut, now()->subHour(), now()->addHour());
        $this->actingAs($manager)->postJson("/api/v1/keys/{$key->id}/archive")
            ->assertConflict()
            ->assertJsonPath('message', 'Registre a devolução da chave antes de arquivar.');

        $open->update(['status' => ReservationStatus::Returned]);
        $future = $this->reservation($key, $student, ReservationStatus::Pending, now()->addDay(), now()->addDay()->addHour());
        $this->actingAs($manager)->postJson("/api/v1/keys/{$key->id}/archive")->assertConflict();

        $future->update(['status' => ReservationStatus::Cancelled]);
        $this->actingAs($manager)->postJson("/api/v1/keys/{$key->id}/archive")
            ->assertOk()
            ->assertJsonPath('data.active', false);

        $this->assertDatabaseHas('reservations', ['id' => $open->id, 'key_id' => $key->id]);
        $this->actingAs($manager)->patchJson("/api/v1/keys/{$key->id}", $this->keyPayload(['code' => 'K1']))->assertConflict();
        $this->actingAs($student)->getJson('/api/v1/keys')->assertJsonCount(0, 'data');
        $this->actingAs($manager)->getJson('/api/v1/keys?status=archived')->assertJsonCount(1, 'data');
    }

    public function test_space_with_active_keys_cannot_be_archived(): void
    {
        $manager = User::factory()->supervisor()->create();
        $space = Space::query()->create(['name' => 'Ateliê']);
        $key = Key::query()->create(['code' => 'A1', 'name' => 'Ateliê', 'space_id' => $space->id]);

        $this->actingAs($manager)->postJson("/api/v1/spaces/{$space->id}/archive")->assertConflict();

        $key->update(['active' => false]);
        $this->actingAs($manager)->postJson("/api/v1/spaces/{$space->id}/archive")->assertOk()->assertJsonPath('data.archived', true);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function keyPayload(array $overrides = []): array
    {
        return array_replace([
            'code' => 'CH-01',
            'name' => 'Sala de dança',
            'description' => 'Cópia principal',
            'space_id' => null,
            'rules' => ['weekdays' => [1, 2, 3, 4, 5], 'windows' => [['start' => '08:00', 'end' => '18:00']], 'maxDurationMinutes' => 240, 'allowedMemberIds' => []],
            'block' => null,
        ], $overrides);
    }

    private function reservation(Key $key, User $user, ReservationStatus $status, \DateTimeInterface $startsAt, \DateTimeInterface $endsAt): Reservation
    {
        return Reservation::query()->create([
            'key_id' => $key->id,
            'user_id' => $user->id,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'status' => $status,
            'purpose' => 'Ensaio',
        ]);
    }
}
