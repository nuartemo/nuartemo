<?php

namespace App\Http\Controllers\Api;

use App\Enums\AccessStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Resources\TeamMemberResource;
use App\Models\User;
use App\Support\LocalTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class UserController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', User::class);

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::enum(Role::class)],
            'status' => ['nullable', Rule::enum(AccessStatus::class)],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $users = User::query()
            ->when($validated['q'] ?? null, function ($query, string $term): void {
                $query->where(fn ($query) => $query->whereLike('name', "%{$term}%")
                    ->orWhereLike('suap_identifier', "%{$term}%"));
            })
            ->when($validated['role'] ?? null, fn ($query, string $role) => $query->where('role', $role))
            ->when($validated['status'] ?? null, function ($query, string $status): void {
                if ($status === AccessStatus::Active->value) {
                    $query->withActiveAccess();
                } else {
                    $query->where('access_status', $status)
                        ->where(fn ($query) => $query->whereNull('suspended_until')->orWhere('suspended_until', '>', now()));
                }
            })
            ->orderBy('name')
            ->paginate($validated['per_page'] ?? 25);

        return TeamMemberResource::collection($users);
    }

    public function show(User $user): TeamMemberResource
    {
        $this->authorize('view', $user);

        return new TeamMemberResource($user);
    }

    public function updateRole(Request $request, User $user): TeamMemberResource
    {
        $validated = $request->validate(['role' => ['required', Rule::enum(Role::class)]]);
        $role = Role::from($validated['role']);

        $this->authorize('assignRole', [$user, $role]);

        DB::transaction(function () use ($user, $role): void {
            $this->lockAdmins();
            $target = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($target->role === Role::Admin && $role !== Role::Admin) {
                $this->ensureAnotherActiveAdmin($target);
            }

            $target->update(['role' => $role]);
        });

        return (new TeamMemberResource($user->refresh()))->additional(['message' => 'Cargo atualizado.']);
    }

    public function updateAccess(Request $request, User $user): TeamMemberResource
    {
        $this->authorize('changeAccess', $user);

        $validated = $request->validate([
            'status' => ['required', Rule::enum(AccessStatus::class)],
            'suspended_until' => ['nullable', 'prohibited_unless:status,suspended', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s'],
        ], [
            'suspended_until.prohibited_unless' => 'Informe prazo apenas para suspensões.',
        ]);

        $status = AccessStatus::from($validated['status']);
        $until = isset($validated['suspended_until']) ? LocalTime::fromApi($validated['suspended_until']) : null;

        if ($until !== null && $until->isPast()) {
            abort(422, 'A suspensão temporária deve terminar no futuro.');
        }

        DB::transaction(function () use ($user, $status, $until): void {
            $this->lockAdmins();
            $target = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($target->role === Role::Admin && $status !== AccessStatus::Active) {
                $this->ensureAnotherActiveAdmin($target);
            }

            $target->update([
                'access_status' => $status,
                'suspended_until' => $status === AccessStatus::Suspended ? $until : null,
            ]);
        });

        $message = match ($status) {
            AccessStatus::Active => 'Acesso reativado.',
            AccessStatus::Suspended => $until ? 'Acesso suspenso temporariamente.' : 'Acesso suspenso por tempo indeterminado.',
            AccessStatus::Revoked => 'Acesso desativado.',
        };

        return (new TeamMemberResource($user->refresh()))->additional(['message' => $message]);
    }

    private function lockAdmins(): void
    {
        User::query()->where('role', Role::Admin->value)->lockForUpdate()->get(['id']);
    }

    private function ensureAnotherActiveAdmin(User $target): void
    {
        $others = User::query()
            ->where('role', Role::Admin->value)
            ->whereKeyNot($target->id)
            ->withActiveAccess()
            ->exists();

        if (! $others) {
            throw new ConflictHttpException('Mantenha pelo menos um administrador ativo.');
        }
    }
}
