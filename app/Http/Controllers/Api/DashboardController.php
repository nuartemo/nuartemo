<?php

namespace App\Http\Controllers\Api;

use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\KeyResource;
use App\Http\Resources\MovementResource;
use App\Http\Resources\ReservationResource;
use App\Http\Resources\SpaceResource;
use App\Http\Resources\TeamMemberResource;
use App\Models\Key;
use App\Models\KeyMovement;
use App\Models\Reservation;
use App\Models\Space;
use App\Models\User;
use App\Support\GlobalAccessRules;
use App\Support\LocalTime;
use App\Support\Permissions;
use App\Support\ReservationWorkflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Resumo do painel no formato DashboardSnapshot, recortado pelo perfil:
 * estudantes recebem só chaves ativas e as próprias reservas; equipe e gestão
 * por permissão. Listas completas ficam nos endpoints paginados.
 */
class DashboardController extends Controller
{
    private const RECENT_DAYS = 60;

    private const MOVEMENT_LIMIT = 200;

    public function show(Request $request): JsonResponse
    {
        ReservationWorkflow::expireOverdue();

        $user = $request->user();
        $staff = $user->isStaff();
        $since = now()->subDays(self::RECENT_DAYS);

        $reservations = Reservation::query()
            ->with('user:id,name,suap_identifier')
            // Estudantes recebem os próprios pedidos e a ocupação dos demais (anonimizada no resource).
            ->when(! $staff, fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('user_id', $user->id)
                ->orWhereIn('status', ReservationStatus::occupyingValues())))
            ->where(function (Builder $query) use ($since): void {
                $query->whereIn('status', [
                    ReservationStatus::Pending->value,
                    ...ReservationStatus::occupyingValues(),
                ])->orWhere('ends_at', '>=', $since);
            })
            ->orderBy('starts_at')
            ->limit(1000)
            ->get();

        return response()->json([
            'data' => [
                'referenceDate' => LocalTime::toApi(now()),
                'currentUser' => (new TeamMemberResource($user))->toArray($request),
                'permissions' => Permissions::for($user),
                'assignableRoles' => Permissions::assignableRoles($user),
                'spaces' => SpaceResource::collection(Space::query()->active()->orderBy('name')->get())->toArray($request),
                'keys' => KeyResource::collection(
                    Key::query()->when(! $staff, fn (Builder $query) => $query->active())->orderBy('name')->get(),
                )->toArray($request),
                'reservations' => ReservationResource::collection($reservations)->toArray($request),
                'movements' => $staff
                    ? MovementResource::collection(
                        KeyMovement::query()->with(['responsible:id,name', 'operator:id,name'])
                            ->latest('occurred_at')->latest('id')->limit(self::MOVEMENT_LIMIT)->get(),
                    )->toArray($request)
                    : [],
                'team' => $user->can('viewAny', User::class)
                    ? TeamMemberResource::collection(User::query()->orderBy('name')->get())->toArray($request)
                    : [],
                'globalRules' => GlobalAccessRules::get()->toArray(),
                'pendingChange' => null,
            ],
        ]);
    }
}
