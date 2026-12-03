<?php

namespace App\Http\Controllers\Api;

use App\Enums\MovementKind;
use App\Http\Controllers\Controller;
use App\Http\Resources\MovementResource;
use App\Models\Key;
use App\Models\KeyMovement;
use App\Support\LocalTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class MovementController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()->isStaff(), 403, 'Seu perfil não pode consultar o histórico.');

        $validated = $request->validate([
            'key_id' => ['nullable', 'integer'],
            'space_id' => ['nullable', 'integer'],
            'kind' => ['nullable', Rule::enum(MovementKind::class)],
            'from' => ['nullable', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s,Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s,Y-m-d'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $movements = KeyMovement::query()
            ->with(['responsible:id,name', 'operator:id,name'])
            ->when($validated['key_id'] ?? null, fn ($query, int $keyId) => $query->where('key_id', $keyId))
            ->when($validated['space_id'] ?? null, fn ($query, int $spaceId) => $query->whereIn(
                'key_id',
                Key::query()->select('id')->where('space_id', $spaceId),
            ))
            ->when($validated['kind'] ?? null, fn ($query, string $kind) => $query->where('kind', $kind))
            ->when($validated['from'] ?? null, fn ($query, string $from) => $query->where('occurred_at', '>=', LocalTime::fromApi($from)))
            ->when($validated['to'] ?? null, fn ($query, string $to) => $query->where('occurred_at', '<', LocalTime::fromApi($to)))
            ->latest('occurred_at')
            ->latest('id')
            ->paginate($validated['per_page'] ?? 25);

        return MovementResource::collection($movements);
    }
}
