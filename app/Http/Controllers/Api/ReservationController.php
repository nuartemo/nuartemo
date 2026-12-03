<?php

namespace App\Http\Controllers\Api;

use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreReservationRequest;
use App\Http\Resources\ReservationResource;
use App\Models\Key;
use App\Models\Reservation;
use App\Support\LocalTime;
use App\Support\ReservationWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class ReservationController extends Controller
{
    public function __construct(private readonly ReservationWorkflow $workflow) {}

    /**
     * Estudantes veem só os próprios pedidos; a equipe vê a fila completa.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Reservation::class);
        ReservationWorkflow::expireOverdue();

        $validated = $request->validate([
            'status' => ['nullable', Rule::in(array_column(ReservationStatus::cases(), 'value'))],
            'key_id' => ['nullable', 'integer'],
            'space_id' => ['nullable', 'integer'],
            'mine' => ['nullable', 'boolean'],
            'from' => ['nullable', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s,Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s,Y-m-d'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $user = $request->user();
        $onlyMine = ! $user->isStaff() || ($validated['mine'] ?? false);

        $reservations = Reservation::query()
            ->with('user:id,name,suap_identifier')
            ->when($onlyMine, fn ($query) => $query->where('user_id', $user->id))
            ->when($validated['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($validated['key_id'] ?? null, fn ($query, int $keyId) => $query->where('key_id', $keyId))
            ->when($validated['space_id'] ?? null, fn ($query, int $spaceId) => $query->whereIn(
                'key_id',
                Key::query()->select('id')->where('space_id', $spaceId),
            ))
            ->when($validated['from'] ?? null, fn ($query, string $from) => $query->where('ends_at', '>', LocalTime::fromApi($from)))
            ->when($validated['to'] ?? null, fn ($query, string $to) => $query->where('starts_at', '<', LocalTime::fromApi($to)))
            ->orderByDesc('starts_at')
            ->paginate($validated['per_page'] ?? 25);

        return ReservationResource::collection($reservations);
    }

    public function show(Reservation $reservation): ReservationResource
    {
        $this->authorize('view', $reservation);

        return new ReservationResource($reservation->load('user:id,name,suap_identifier'));
    }

    public function store(StoreReservationRequest $request): JsonResponse
    {
        $this->authorize('create', Reservation::class);

        $data = $request->reservationData();

        if ($data['mode'] === 'now' || $data['user_id'] !== null) {
            $this->authorize('operate', Reservation::class);
        }

        $reservation = $this->workflow->create($request->user(), $data);

        $message = match ($reservation->status) {
            ReservationStatus::CheckedOut => 'Retirada registrada.',
            ReservationStatus::Approved => 'Reserva agendada.',
            default => 'Solicitação enviada para aprovação.',
        };

        return $this->respond($reservation, $message, 201);
    }

    public function update(Request $request, Reservation $reservation): JsonResponse
    {
        $this->authorize('update', $reservation);

        $validated = $request->validate([
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s'],
        ]);

        $reservation = $this->workflow->reschedule($request->user(), $reservation, $validated['starts_at'], $validated['ends_at']);

        return $this->respond($reservation, $reservation->status === ReservationStatus::Pending
            ? 'Pedido reagendado e enviado para análise.'
            : 'Reserva reagendada.');
    }

    public function approve(Request $request, Reservation $reservation): JsonResponse
    {
        $this->authorize('approve', $reservation);

        return $this->respond(
            $this->workflow->approve($request->user(), $reservation, $this->reason($request)),
            'Reserva aprovada.',
        );
    }

    public function reject(Request $request, Reservation $reservation): JsonResponse
    {
        $this->authorize('reject', $reservation);

        return $this->respond(
            $this->workflow->reject($request->user(), $reservation, $this->reason($request, required: true)),
            'Solicitação rejeitada.',
        );
    }

    public function checkout(Request $request, Reservation $reservation): JsonResponse
    {
        $this->authorize('checkout', $reservation);

        return $this->respond($this->workflow->checkout($request->user(), $reservation), 'Retirada registrada.');
    }

    public function returnKey(Request $request, Reservation $reservation): JsonResponse
    {
        $this->authorize('returnKey', $reservation);

        $validated = $request->validate(['notes' => ['nullable', 'string', 'max:500']]);

        return $this->respond(
            $this->workflow->return($request->user(), $reservation, $validated['notes'] ?? null),
            'Devolução registrada.',
        );
    }

    public function cancel(Request $request, Reservation $reservation): JsonResponse
    {
        $this->authorize('cancel', $reservation);

        return $this->respond(
            $this->workflow->cancel($request->user(), $reservation, $this->reason($request)),
            'Reserva cancelada.',
        );
    }

    private function reason(Request $request, bool $required = false): ?string
    {
        $validated = $request->validate(
            ['reason' => [$required ? 'required' : 'nullable', 'string', 'max:500']],
            ['reason.required' => 'Informe a justificativa.'],
        );

        return isset($validated['reason']) ? trim($validated['reason']) : null;
    }

    private function respond(Reservation $reservation, string $message, int $status = 200): JsonResponse
    {
        return (new ReservationResource($reservation->load('user:id,name,suap_identifier')))
            ->additional(['message' => $message])
            ->response()
            ->setStatusCode($status);
    }
}
