<?php

namespace App\Http\Controllers\Api;

use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\KeyResource;
use App\Models\Key;
use App\Models\Space;
use App\Support\AccessRules;
use App\Support\LocalTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class KeyController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Key::class);

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'space_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['active', 'archived', 'all'])],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $status = $request->user()->isStaff() ? ($validated['status'] ?? 'active') : 'active';

        $keys = Key::query()
            ->when($status !== 'all', fn ($query) => $query->where('active', $status === 'active'))
            ->when($validated['space_id'] ?? null, fn ($query, int $spaceId) => $query->where('space_id', $spaceId))
            ->when($validated['q'] ?? null, function ($query, string $term): void {
                $query->where(fn ($query) => $query->whereLike('name', "%{$term}%")
                    ->orWhereLike('code', "%{$term}%")
                    ->orWhereLike('description', "%{$term}%"));
            })
            ->orderBy('name')
            ->paginate($validated['per_page'] ?? 25);

        return KeyResource::collection($keys);
    }

    public function show(Key $key): KeyResource
    {
        $this->authorize('view', $key);

        return new KeyResource($key);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Key::class);

        $key = DB::transaction(fn (): Key => Key::query()->create($this->validated($request)));

        return (new KeyResource($key))
            ->additional(['message' => 'Chave cadastrada.'])
            ->response()
            ->setStatusCode(201);
    }

    public function update(Request $request, Key $key): KeyResource
    {
        $this->authorize('update', $key);

        if (! $key->active) {
            throw new ConflictHttpException('Esta chave está arquivada.');
        }

        DB::transaction(fn () => $key->update($this->validated($request, $key)));

        return (new KeyResource($key->refresh()))->additional(['message' => 'Chave atualizada.']);
    }

    public function archive(Key $key): KeyResource
    {
        $this->authorize('archive', $key);

        DB::transaction(function () use ($key): void {
            $key = Key::query()->lockForUpdate()->findOrFail($key->id);

            if ($key->reservations()->where('status', ReservationStatus::CheckedOut->value)->exists()) {
                throw new ConflictHttpException('Registre a devolução da chave antes de arquivar.');
            }

            if ($key->reservations()
                ->whereIn('status', [ReservationStatus::Pending->value, ReservationStatus::Approved->value])
                ->where('ends_at', '>', now())
                ->exists()) {
                throw new ConflictHttpException('Cancele ou rejeite os pedidos e reservas futuras desta chave antes de arquivar.');
            }

            // Arquivar preserva a chave, as reservas e o histórico de movimentações.
            $key->update(['active' => false, 'archived_at' => now()]);
        });

        return (new KeyResource($key->refresh()))->additional(['message' => 'Chave arquivada.']);
    }

    public function updateBlock(Request $request, Key $key): KeyResource
    {
        $this->authorize('block', $key);

        if (! $key->active) {
            throw new ConflictHttpException('Esta chave está arquivada.');
        }

        $request->validate($this->blockRules());
        $key->update($this->blockAttributes($request->input('block')));

        return (new KeyResource($key->refresh()))->additional([
            'message' => $key->hasBlock() ? 'Chave bloqueada.' : 'Chave desbloqueada.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Key $key = null): array
    {
        $request->merge(['code' => trim((string) $request->input('code')), 'name' => trim((string) $request->input('name'))]);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/\A[\pL\pN._\/-]+\z/u', Rule::unique('keys', 'code')->ignore($key?->id)],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'space_id' => ['nullable', 'integer', Rule::exists('spaces', 'id')->whereNull('archived_at')],
            'new_space' => ['nullable', 'array'],
            'new_space.name' => ['required_with:new_space', 'string', 'max:120'],
            'new_space.block' => ['nullable', 'string', 'max:60'],
            'new_space.room' => ['nullable', 'string', 'max:60'],
            ...AccessRules::validationRules('rules'),
            ...$this->blockRules(),
        ], [
            'code.required' => 'Informe o código da chave.',
            'code.unique' => 'Já existe uma chave com este código.',
            'code.regex' => 'O código aceita letras, números, ponto, hífen, barra e sublinhado.',
            'name.required' => 'Informe o nome da chave.',
            'space_id.exists' => 'Selecione uma sala válida.',
            'new_space.name.required_with' => 'Informe o nome da sala.',
            'rules.weekdays.required' => 'Selecione ao menos um dia da semana.',
            'rules.windows.*.end.after' => 'Confira as faixas horárias: o início deve ser antes do fim.',
        ]);

        $spaceId = $validated['space_id'] ?? null;

        if (! empty($validated['new_space'])) {
            $space = Space::query()->firstOrCreate([
                'name' => trim($validated['new_space']['name']),
                'block' => trim($validated['new_space']['block'] ?? ''),
                'room' => trim($validated['new_space']['room'] ?? ''),
            ]);

            if ($space->isArchived()) {
                throw ValidationException::withMessages(['new_space.name' => 'Esta sala está arquivada.']);
            }

            $spaceId = $space->id;
        }

        return [
            'code' => $validated['code'],
            'name' => $validated['name'],
            'description' => isset($validated['description']) ? trim($validated['description']) : null,
            'space_id' => $spaceId,
            'rules' => AccessRules::fromArray($validated['rules'])->toArray(),
            ...$this->blockAttributes($validated['block'] ?? null),
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function blockRules(): array
    {
        return [
            'block' => ['nullable', 'array'],
            'block.kind' => ['required_with:block', Rule::in(['temporary', 'permanent'])],
            'block.reason' => ['required_with:block', 'string', 'max:255'],
            'block.starts_at' => ['required_if:block.kind,temporary', 'nullable', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s'],
            'block.ends_at' => ['required_if:block.kind,temporary', 'nullable', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s', 'after:block.starts_at'],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $block
     * @return array<string, mixed>
     */
    private function blockAttributes(?array $block): array
    {
        if (! $block) {
            return ['block_kind' => null, 'block_reason' => null, 'block_starts_at' => null, 'block_ends_at' => null];
        }

        $temporary = $block['kind'] === 'temporary';
        $endsAt = $temporary ? LocalTime::fromApi($block['ends_at']) : null;

        if ($endsAt !== null && $endsAt->isPast()) {
            throw ValidationException::withMessages(['block.ends_at' => 'O bloqueio temporário precisa terminar no futuro.']);
        }

        return [
            'block_kind' => $block['kind'],
            'block_reason' => trim($block['reason']),
            'block_starts_at' => $temporary ? LocalTime::fromApi($block['starts_at']) : null,
            'block_ends_at' => $endsAt,
        ];
    }
}
