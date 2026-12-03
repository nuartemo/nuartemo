<?php

namespace App\Support;

use App\Enums\MovementKind;
use App\Enums\ReservationStatus;
use App\Models\Key;
use App\Models\KeyMovement;
use App\Models\Reservation;
use App\Models\Space;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Ciclo de vida das reservas. Toda transição revalida estado, período, bloqueios,
 * regras e conflitos dentro de uma transação que trava a sala (ou a chave sem sala),
 * para que duas operações simultâneas não ocupem o mesmo horário.
 */
final class ReservationWorkflow
{
    /**
     * Cria uma solicitação (estudante), um agendamento aprovado (equipe) ou uma
     * retirada imediata (equipe, modo "now").
     *
     * @param  array{key_id: int, mode: string, starts_at?: string|null, ends_at: string, purpose: string, notes?: string|null, user_id?: int|null}  $data
     */
    public function create(User $actor, array $data): Reservation
    {
        return DB::transaction(function () use ($actor, $data): Reservation {
            $key = $this->lockKey((int) $data['key_id']);
            $responsible = isset($data['user_id']) && $actor->isStaff()
                ? User::query()->findOrFail($data['user_id'])
                : $actor;

            $now = CarbonImmutable::now();
            $immediate = $data['mode'] === 'now';
            $startsAt = $immediate ? $now : LocalTime::fromApi((string) $data['starts_at']);
            $endsAt = LocalTime::fromApi($data['ends_at']);

            $this->ensureResponsibleIsActive($responsible);
            $this->ensureValidPeriod($startsAt, $endsAt, $now);
            $this->ensureUsable($key, $startsAt, $endsAt, $responsible);
            $this->ensureNoConflict($key, $startsAt, $endsAt);

            $status = match (true) {
                $immediate => ReservationStatus::CheckedOut,
                $actor->isStaff() => ReservationStatus::Approved,
                default => ReservationStatus::Pending,
            };

            $reservation = Reservation::query()->create([
                'key_id' => $key->id,
                'user_id' => $responsible->id,
                'created_by' => $actor->id,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'purpose' => trim($data['purpose']),
                'notes' => isset($data['notes']) ? trim($data['notes']) : null,
                'status' => $status,
                'approved_by' => $status === ReservationStatus::Pending ? null : $actor->id,
                'approved_at' => $status === ReservationStatus::Pending ? null : $now,
                'checked_out_at' => $immediate ? $now : null,
                'checked_out_by' => $immediate ? $actor->id : null,
            ]);

            if ($immediate) {
                $this->recordMovement($reservation, MovementKind::Withdrawal, $actor, $now);
            }

            return $reservation;
        });
    }

    public function approve(User $actor, Reservation $reservation, ?string $reason): Reservation
    {
        return $this->transition($reservation, function (Reservation $reservation, Key $key, CarbonImmutable $now) use ($actor, $reason): void {
            $this->ensureStatus($reservation, [ReservationStatus::Pending], 'Somente pedidos pendentes podem ser aprovados.');

            if ($reservation->user_id === $actor->id) {
                throw new ConflictHttpException('Você não pode aprovar o próprio pedido.');
            }

            $startsAt = CarbonImmutable::instance($reservation->starts_at);
            $endsAt = CarbonImmutable::instance($reservation->ends_at);

            if ($endsAt <= $now) {
                throw new ConflictHttpException('O período deste pedido já terminou.');
            }

            $this->ensureResponsibleIsActive($reservation->user);
            $this->ensureUsable($key, $startsAt, $endsAt, $reservation->user);
            $this->ensureNoConflict($key, $startsAt, $endsAt, $reservation->id);

            $reservation->fill([
                'status' => ReservationStatus::Approved,
                'approved_by' => $actor->id,
                'approved_at' => $now,
                'decision_reason' => $reason,
            ]);
        });
    }

    public function reject(User $actor, Reservation $reservation, ?string $reason): Reservation
    {
        return $this->transition($reservation, function (Reservation $reservation, Key $key, CarbonImmutable $now) use ($actor, $reason): void {
            $this->ensureStatus($reservation, [ReservationStatus::Pending], 'Somente pedidos pendentes podem ser rejeitados.');

            $reservation->fill([
                'status' => ReservationStatus::Rejected,
                'approved_by' => $actor->id,
                'approved_at' => $now,
                'decision_reason' => $reason,
            ]);
        });
    }

    public function checkout(User $actor, Reservation $reservation): Reservation
    {
        return $this->transition($reservation, function (Reservation $reservation, Key $key, CarbonImmutable $now) use ($actor): void {
            $this->ensureStatus($reservation, [ReservationStatus::Approved], 'Somente reservas aprovadas podem registrar retirada.');

            if ($reservation->starts_at > $now) {
                throw new ConflictHttpException('Aguarde o horário de início da reserva.');
            }

            $endsAt = CarbonImmutable::instance($reservation->ends_at);
            if ($endsAt <= $now) {
                throw new ConflictHttpException('O período desta reserva já terminou.');
            }

            if (! $key->active) {
                throw new ConflictHttpException('Esta chave está arquivada.');
            }

            $this->ensureResponsibleIsActive($reservation->user);
            $this->ensureUsable($key, $now, $endsAt, $reservation->user);
            $this->ensureNoConflict($key, $now, $endsAt, $reservation->id);

            $reservation->fill([
                'status' => ReservationStatus::CheckedOut,
                'checked_out_at' => $now,
                'checked_out_by' => $actor->id,
            ]);
            $reservation->save();
            $this->recordMovement($reservation, MovementKind::Withdrawal, $actor, $now);
        });
    }

    public function return(User $actor, Reservation $reservation, ?string $notes): Reservation
    {
        return $this->transition($reservation, function (Reservation $reservation, Key $key, CarbonImmutable $now) use ($actor, $notes): void {
            $this->ensureStatus($reservation, [ReservationStatus::CheckedOut], 'Esta chave não tem uma retirada em aberto.');

            // A devolução é aceita mesmo que o responsável esteja suspenso ou a chave arquivada.
            $reservation->fill([
                'status' => ReservationStatus::Returned,
                'returned_at' => $now,
                'returned_by' => $actor->id,
                'return_notes' => $notes,
            ]);
            $reservation->save();
            $this->recordMovement($reservation, MovementKind::Return, $actor, $now);
        });
    }

    public function cancel(User $actor, Reservation $reservation, ?string $reason): Reservation
    {
        return $this->transition($reservation, function (Reservation $reservation, Key $key, CarbonImmutable $now) use ($actor, $reason): void {
            $this->ensureStatus(
                $reservation,
                [ReservationStatus::Pending, ReservationStatus::Approved],
                'Somente pedidos pendentes ou reservas ainda não retiradas podem ser canceladas. Chaves em uso seguem o fluxo de devolução.',
            );

            $reservation->fill([
                'status' => ReservationStatus::Cancelled,
                'cancelled_by' => $actor->id,
                'cancelled_at' => $now,
                'cancel_reason' => $reason,
            ]);
        });
    }

    /**
     * Reagenda um pedido pendente ou reserva aprovada. Quando quem altera não é da
     * equipe, uma reserva aprovada volta para análise.
     */
    public function reschedule(User $actor, Reservation $reservation, string $startsAt, string $endsAt): Reservation
    {
        return $this->transition($reservation, function (Reservation $reservation, Key $key, CarbonImmutable $now) use ($actor, $startsAt, $endsAt): void {
            $this->ensureStatus(
                $reservation,
                [ReservationStatus::Pending, ReservationStatus::Approved],
                'Somente pedidos pendentes ou reservas ainda não retiradas podem ser reagendados.',
            );

            $from = LocalTime::fromApi($startsAt);
            $to = LocalTime::fromApi($endsAt);

            $this->ensureValidPeriod($from, $to, $now);
            $this->ensureUsable($key, $from, $to, $reservation->user);
            $this->ensureNoConflict($key, $from, $to, $reservation->id);

            $reservation->fill(['starts_at' => $from, 'ends_at' => $to]);

            if (! $actor->isStaff() && $reservation->status === ReservationStatus::Approved) {
                $reservation->fill([
                    'status' => ReservationStatus::Pending,
                    'approved_by' => null,
                    'approved_at' => null,
                    'decision_reason' => null,
                ]);
            }
        });
    }

    /**
     * Reservas aprovadas cujo período terminou sem retirada passam a expiradas.
     */
    public static function expireOverdue(): int
    {
        return Reservation::query()
            ->where('status', ReservationStatus::Approved->value)
            ->where('ends_at', '<=', now())
            ->update(['status' => ReservationStatus::Expired->value, 'updated_at' => now()]);
    }

    /**
     * @param  callable(Reservation, Key, CarbonImmutable): void  $change
     */
    private function transition(Reservation $reservation, callable $change): Reservation
    {
        return DB::transaction(function () use ($reservation, $change): Reservation {
            $key = $this->lockKey($reservation->key_id, requireActive: false);
            $locked = Reservation::query()->with('user')->lockForUpdate()->findOrFail($reservation->id);

            $change($locked, $key, CarbonImmutable::now());

            if ($locked->isDirty()) {
                $locked->save();
            }

            return $locked->refresh();
        });
    }

    /**
     * Trava a sala da chave (quando existe) e a própria chave, serializando
     * operações concorrentes sobre o mesmo espaço.
     */
    private function lockKey(int $keyId, bool $requireActive = true): Key
    {
        $spaceId = Key::query()->whereKey($keyId)->value('space_id');

        if ($spaceId !== null) {
            Space::query()->whereKey($spaceId)->lockForUpdate()->first();
        }

        $key = Key::query()->whereKey($keyId)->lockForUpdate()->first();

        if (! $key || ($requireActive && ! $key->active)) {
            throw ValidationException::withMessages(['key_id' => 'Esta chave não está disponível.']);
        }

        return $key;
    }

    private function ensureResponsibleIsActive(User $user): void
    {
        if (! $user->hasActiveAccess()) {
            throw new ConflictHttpException('A pessoa responsável está com o acesso suspenso ou desativado.');
        }
    }

    private function ensureValidPeriod(CarbonImmutable $startsAt, CarbonImmutable $endsAt, CarbonImmutable $now): void
    {
        if ($endsAt <= $startsAt) {
            throw ValidationException::withMessages(['ends_at' => 'A devolução prevista deve ser depois do início.']);
        }

        // Tolerância de um minuto para o relógio do navegador.
        if ($startsAt < $now->subMinute() || $endsAt <= $now) {
            throw ValidationException::withMessages(['starts_at' => 'Escolha um período que ainda não passou.']);
        }
    }

    private function ensureUsable(Key $key, CarbonImmutable $startsAt, CarbonImmutable $endsAt, User $responsible): void
    {
        if ($key->isBlockedDuring($startsAt, $endsAt)) {
            throw new ConflictHttpException("Esta chave está bloqueada: {$key->block_reason}");
        }

        GlobalAccessRules::get()->enforce($startsAt, $endsAt, $responsible->id);
        $key->accessRules()->enforce($startsAt, $endsAt, $responsible->id);
    }

    private function ensureNoConflict(Key $key, CarbonImmutable $startsAt, CarbonImmutable $endsAt, ?int $ignoredReservationId = null): void
    {
        $conflict = Reservation::query()
            ->conflictingWith($key, $startsAt, $endsAt)
            ->when($ignoredReservationId, fn ($query) => $query->whereKeyNot($ignoredReservationId))
            ->exists();

        if ($conflict) {
            throw new ConflictHttpException('A sala já está reservada ou com chave retirada nesse período.');
        }
    }

    /**
     * @param  list<ReservationStatus>  $allowed
     */
    private function ensureStatus(Reservation $reservation, array $allowed, string $message): void
    {
        if (! in_array($reservation->status, $allowed, true)) {
            throw new ConflictHttpException($message);
        }
    }

    private function recordMovement(Reservation $reservation, MovementKind $kind, User $operator, CarbonImmutable $at): void
    {
        KeyMovement::query()->create([
            'key_id' => $reservation->key_id,
            'reservation_id' => $reservation->id,
            'kind' => $kind,
            'occurred_at' => $at,
            'responsible_id' => $reservation->user_id,
            'operator_id' => $operator->id,
        ]);
    }
}
