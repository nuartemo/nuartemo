<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Models\Key;
use App\Models\Reservation;
use App\Models\Space;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Horários da API são civis de America/Fortaleza (UTC-3). "Agora" é
 * quarta-feira, 10/03/2027, 09:00 em Fortaleza.
 */
class ReservationLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private Space $space;

    private Key $key;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 12:00:00');
        $this->space = Space::query()->create(['name' => 'Sala de dança', 'block' => 'A', 'room' => '1']);
        $this->key = Key::query()->create(['code' => 'DAN-1', 'name' => 'Sala de dança', 'space_id' => $this->space->id]);
    }

    public function test_student_request_stays_pending_and_does_not_block_the_slot(): void
    {
        $student = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($student)->postJson('/api/v1/reservations', $this->request('10:00', '11:00'))
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.startsAt', '2027-03-10T10:00:00')
            ->assertJsonPath('message', 'Solicitação enviada para aprovação.');

        $this->assertDatabaseHas('reservations', ['user_id' => $student->id, 'starts_at' => '2027-03-10 13:00:00']);

        $this->actingAs($other)->postJson('/api/v1/reservations', $this->request('10:30', '11:30'))
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');
    }

    public function test_students_see_only_their_own_requests_and_cannot_operate(): void
    {
        $student = User::factory()->create();
        $mine = $this->reservation($student, ReservationStatus::Pending, '10:00', '11:00');
        $theirs = $this->reservation(User::factory()->create(), ReservationStatus::Pending, '12:00', '13:00');

        $this->actingAs($student)->getJson('/api/v1/reservations')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
        $this->actingAs($student)->getJson("/api/v1/reservations/{$theirs->id}")->assertForbidden();
        $this->actingAs($student)->postJson("/api/v1/reservations/{$theirs->id}/cancel")->assertForbidden();
        $this->actingAs($student)->postJson("/api/v1/reservations/{$mine->id}/approve")->assertForbidden();
        $this->actingAs($student)->postJson('/api/v1/reservations', [...$this->request('10:00', '11:00'), 'mode' => 'now'])->assertForbidden();
        $this->actingAs($student)->getJson('/api/v1/movements')->assertForbidden();
    }

    public function test_bolsista_approves_with_conflict_check_by_space(): void
    {
        $bolsista = User::factory()->bolsista()->create();
        $first = $this->reservation(User::factory()->create(), ReservationStatus::Pending, '10:00', '11:00');
        // Outra cópia de chave da mesma sala.
        $copy = Key::query()->create(['code' => 'DAN-2', 'name' => 'Sala de dança (cópia)', 'space_id' => $this->space->id]);
        $second = $this->reservation(User::factory()->create(), ReservationStatus::Pending, '10:30', '11:30', $copy);
        $adjacent = $this->reservation(User::factory()->create(), ReservationStatus::Pending, '11:00', '12:00');

        $this->actingAs($bolsista)->postJson("/api/v1/reservations/{$first->id}/approve", ['reason' => 'Ok'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.decidedBy', $bolsista->id);

        $this->actingAs($bolsista)->postJson("/api/v1/reservations/{$second->id}/approve")
            ->assertConflict()
            ->assertJsonPath('message', 'A sala já está reservada ou com chave retirada nesse período.');
        $this->actingAs($bolsista)->postJson("/api/v1/reservations/{$adjacent->id}/approve")->assertOk();

        // Aprovar de novo não duplica: o pedido já não está pendente.
        $this->actingAs($bolsista)->postJson("/api/v1/reservations/{$first->id}/approve")->assertConflict();
        $this->assertSame(ReservationStatus::Pending, $second->refresh()->status);
    }

    public function test_nobody_approves_their_own_request_and_rejection_needs_a_reason(): void
    {
        $bolsista = User::factory()->bolsista()->create();
        $own = $this->reservation($bolsista, ReservationStatus::Pending, '10:00', '11:00');
        $other = $this->reservation(User::factory()->create(), ReservationStatus::Pending, '12:00', '13:00');

        $this->actingAs($bolsista)->postJson("/api/v1/reservations/{$own->id}/approve")->assertConflict();
        $this->actingAs($bolsista)->postJson("/api/v1/reservations/{$other->id}/reject")->assertJsonValidationErrors('reason');
        $this->actingAs($bolsista)->postJson("/api/v1/reservations/{$other->id}/reject", ['reason' => 'Sala em manutenção'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.decisionReason', 'Sala em manutenção');
    }

    public function test_staff_schedule_is_approved_and_immediate_withdrawal_records_movement(): void
    {
        $bolsista = User::factory()->bolsista()->create();

        $this->actingAs($bolsista)->postJson('/api/v1/reservations', $this->request('13:00', '14:00'))
            ->assertCreated()->assertJsonPath('data.status', 'approved');

        $this->actingAs($bolsista)->postJson('/api/v1/reservations', ['key_id' => $this->key->id, 'mode' => 'now', 'ends_at' => '2027-03-10T10:00', 'purpose' => 'Atendimento'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'checked_out')
            ->assertJsonPath('data.checkedOutAt', '2027-03-10T09:00:00');

        $this->assertDatabaseHas('key_movements', ['kind' => 'withdrawal', 'responsible_id' => $bolsista->id, 'operator_id' => $bolsista->id]);

        // A sala está ocupada pela retirada aberta.
        $this->actingAs($bolsista)->postJson('/api/v1/reservations', ['key_id' => $this->key->id, 'mode' => 'now', 'ends_at' => '2027-03-10T09:30', 'purpose' => 'Outra'])
            ->assertConflict();
    }

    public function test_checkout_and_return_record_operator_responsible_and_reject_repeats(): void
    {
        $bolsista = User::factory()->bolsista()->create();
        $student = User::factory()->create();
        $reservation = $this->reservation($student, ReservationStatus::Approved, '09:30', '11:00');

        $this->actingAs($bolsista)->postJson("/api/v1/reservations/{$reservation->id}/checkout")
            ->assertConflict()
            ->assertJsonPath('message', 'Aguarde o horário de início da reserva.');

        $this->travel(31)->minutes();
        $this->actingAs($bolsista)->postJson("/api/v1/reservations/{$reservation->id}/checkout")->assertOk()->assertJsonPath('data.status', 'checked_out');
        $this->actingAs($bolsista)->postJson("/api/v1/reservations/{$reservation->id}/checkout")->assertConflict();

        $this->travel(2)->hours();
        $this->actingAs($bolsista)->postJson("/api/v1/reservations/{$reservation->id}/return", ['notes' => 'Devolvida com atraso'])
            ->assertOk()
            ->assertJsonPath('data.status', 'returned')
            ->assertJsonPath('data.returnNotes', 'Devolvida com atraso');
        $this->actingAs($bolsista)->postJson("/api/v1/reservations/{$reservation->id}/return")->assertConflict();

        $this->assertDatabaseCount('key_movements', 2);
        $this->assertDatabaseHas('key_movements', ['kind' => 'return', 'responsible_id' => $student->id, 'operator_id' => $bolsista->id]);

        $this->actingAs($bolsista)->getJson('/api/v1/movements?key_id='.$this->key->id)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.kind', 'return')
            ->assertJsonPath('data.0.responsible', $student->name);
    }

    public function test_suspended_responsible_cannot_withdraw_but_open_key_can_be_returned(): void
    {
        $bolsista = User::factory()->bolsista()->create();
        $student = User::factory()->create();
        $approved = $this->reservation($student, ReservationStatus::Approved, '08:30', '10:00');
        $open = $this->reservation($student, ReservationStatus::CheckedOut, '06:00', '07:00', Key::query()->create(['code' => 'X', 'name' => 'X']));

        $student->update(['access_status' => 'suspended']);

        $this->actingAs($bolsista)->postJson("/api/v1/reservations/{$approved->id}/checkout")->assertConflict();
        $this->actingAs($bolsista)->postJson("/api/v1/reservations/{$open->id}/return")->assertOk();
    }

    public function test_cancel_and_reschedule_rules(): void
    {
        $student = User::factory()->create();
        $bolsista = User::factory()->bolsista()->create();
        $approved = $this->reservation($student, ReservationStatus::Approved, '10:00', '11:00');
        $busy = $this->reservation(User::factory()->create(), ReservationStatus::Approved, '14:00', '15:00');

        $this->actingAs($student)->patchJson("/api/v1/reservations/{$approved->id}", ['starts_at' => '2027-03-10T14:30', 'ends_at' => '2027-03-10T15:30'])
            ->assertConflict();
        $this->actingAs($student)->patchJson("/api/v1/reservations/{$approved->id}", ['starts_at' => '2027-03-10T16:00', 'ends_at' => '2027-03-10T17:00'])
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.startsAt', '2027-03-10T16:00:00');

        $this->actingAs($student)->postJson("/api/v1/reservations/{$approved->id}/cancel", ['reason' => 'Mudança de planos'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancelReason', 'Mudança de planos');
        $this->actingAs($student)->postJson("/api/v1/reservations/{$approved->id}/cancel")->assertConflict();

        $busy->update(['status' => ReservationStatus::CheckedOut]);
        $this->actingAs($bolsista)->postJson("/api/v1/reservations/{$busy->id}/cancel")
            ->assertConflict();
    }

    public function test_blocks_and_rules_are_enforced_on_request_and_approval(): void
    {
        $student = User::factory()->create();
        $bolsista = User::factory()->bolsista()->create();
        $pending = $this->reservation($student, ReservationStatus::Pending, '10:00', '11:00');

        $this->key->update(['block_kind' => 'permanent', 'block_reason' => 'Reforma']);
        $this->actingAs($student)->postJson('/api/v1/reservations', $this->request('12:00', '13:00'))
            ->assertConflict()
            ->assertJsonPath('message', 'Esta chave está bloqueada: Reforma');
        $this->actingAs($bolsista)->postJson("/api/v1/reservations/{$pending->id}/approve")->assertConflict();

        $this->key->update(['block_kind' => null, 'block_reason' => null, 'rules' => ['weekdays' => [1, 2, 3, 4, 5], 'windows' => [['start' => '08:00', 'end' => '12:00']], 'maxDurationMinutes' => 90, 'allowedMemberIds' => []]]);
        $this->actingAs($student)->postJson('/api/v1/reservations', $this->request('13:00', '14:00'))
            ->assertJsonValidationErrors(['starts_at' => 'fora dos horários autorizados']);
        $this->actingAs($student)->postJson('/api/v1/reservations', $this->request('10:00', '12:00'))
            ->assertJsonValidationErrors(['starts_at' => 'duração máxima']);
        $this->actingAs($student)->postJson('/api/v1/reservations', ['key_id' => $this->key->id, 'starts_at' => '2027-03-13T10:00', 'ends_at' => '2027-03-13T11:00', 'purpose' => 'Sábado'])
            ->assertJsonValidationErrors(['starts_at' => 'dia não autorizado']);

        $this->actingAs(User::factory()->supervisor()->create())->putJson('/api/v1/settings/access-rules', [
            'rules' => ['weekdays' => [0, 1, 2, 3, 4, 5, 6], 'windows' => [], 'maxDurationMinutes' => 30, 'allowedMemberIds' => []],
        ])->assertOk();
        $this->actingAs($student)->postJson('/api/v1/reservations', $this->request('10:00', '11:00'))
            ->assertJsonValidationErrors(['starts_at' => '30 minutos']);
        $this->actingAs($bolsista)->putJson('/api/v1/settings/access-rules', ['rules' => []])->assertForbidden();
    }

    public function test_past_periods_are_rejected_and_unclaimed_approvals_expire(): void
    {
        $student = User::factory()->create();

        $this->actingAs($student)->postJson('/api/v1/reservations', $this->request('07:00', '08:00'))
            ->assertJsonValidationErrors('starts_at');
        $this->actingAs($student)->postJson('/api/v1/reservations', $this->request('11:00', '10:00'))
            ->assertJsonValidationErrors('ends_at');

        $approved = $this->reservation($student, ReservationStatus::Approved, '09:00', '10:00');
        $this->travel(2)->hours();

        $this->artisan('reservations:expire')->assertSuccessful();
        $this->assertSame(ReservationStatus::Expired, $approved->refresh()->status);
    }

    public function test_dashboard_is_scoped_by_role(): void
    {
        $student = User::factory()->create();
        $other = User::factory()->create();
        $this->reservation($student, ReservationStatus::Pending, '10:00', '11:00');
        $this->reservation($other, ReservationStatus::Approved, '12:00', '13:00');
        Key::query()->create(['code' => 'OLD', 'name' => 'Antiga', 'active' => false]);

        $this->reservation($other, ReservationStatus::Pending, '14:00', '15:00');

        // Estudante vê a ocupação de terceiros sem dados pessoais, e não vê pedidos alheios.
        $this->actingAs($student)->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.currentUser.role', 'estudante')
            ->assertJsonCount(1, 'data.keys')
            ->assertJsonCount(2, 'data.reservations')
            ->assertJsonPath('data.reservations.0.borrower', $student->name)
            ->assertJsonPath('data.reservations.1.borrower', 'Ocupado')
            ->assertJsonPath('data.reservations.1.registration', '')
            ->assertJsonPath('data.reservations.1.purpose', '')
            ->assertJsonPath('data.team', [])
            ->assertJsonPath('data.movements', []);

        $this->actingAs(User::factory()->bolsista()->create())->getJson('/api/v1/dashboard')
            ->assertJsonCount(2, 'data.keys')
            ->assertJsonCount(3, 'data.reservations')
            ->assertJsonPath('data.team', []);

        $this->actingAs(User::factory()->supervisor()->create())->getJson('/api/v1/dashboard')
            ->assertJsonCount(4, 'data.team');
    }

    /**
     * @return array<string, mixed>
     */
    private function request(string $from, string $to): array
    {
        return [
            'key_id' => $this->key->id,
            'starts_at' => "2027-03-10T{$from}",
            'ends_at' => "2027-03-10T{$to}",
            'purpose' => 'Ensaio',
        ];
    }

    private function reservation(User $user, ReservationStatus $status, string $from, string $to, ?Key $key = null): Reservation
    {
        return Reservation::query()->create([
            'key_id' => ($key ?? $this->key)->id,
            'user_id' => $user->id,
            'starts_at' => now()->setTimezone('America/Fortaleza')->setTimeFromTimeString($from)->utc(),
            'ends_at' => now()->setTimezone('America/Fortaleza')->setTimeFromTimeString($to)->utc(),
            'status' => $status,
            'purpose' => 'Ensaio',
            'checked_out_at' => $status === ReservationStatus::CheckedOut ? now() : null,
        ]);
    }
}
