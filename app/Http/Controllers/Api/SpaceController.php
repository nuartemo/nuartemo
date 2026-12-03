<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\SpaceResource;
use App\Models\Space;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class SpaceController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Space::class);

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'archived' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $spaces = Space::query()
            ->when(! ($validated['archived'] ?? false) || ! $request->user()->isManager(), fn ($query) => $query->active())
            ->when($validated['q'] ?? null, function ($query, string $term): void {
                $query->where(fn ($query) => $query->whereLike('name', "%{$term}%")
                    ->orWhereLike('block', "%{$term}%")
                    ->orWhereLike('room', "%{$term}%"));
            })
            ->orderBy('name')
            ->paginate($validated['per_page'] ?? 25);

        return SpaceResource::collection($spaces);
    }

    public function show(Space $space): SpaceResource
    {
        $this->authorize('view', $space);

        return new SpaceResource($space);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Space::class);

        $space = Space::query()->create($this->validated($request));

        return (new SpaceResource($space))
            ->additional(['message' => 'Sala cadastrada.'])
            ->response()
            ->setStatusCode(201);
    }

    public function update(Request $request, Space $space): SpaceResource
    {
        $this->authorize('update', $space);

        $space->update($this->validated($request, $space));

        return (new SpaceResource($space))->additional(['message' => 'Sala atualizada.']);
    }

    public function archive(Space $space): SpaceResource
    {
        $this->authorize('archive', $space);

        if ($space->keys()->where('active', true)->exists()) {
            throw new ConflictHttpException('Arquive ou mova as chaves desta sala antes de arquivá-la.');
        }

        $space->update(['archived_at' => $space->archived_at ?? now()]);

        return (new SpaceResource($space))->additional(['message' => 'Sala arquivada.']);
    }

    /**
     * @return array{name: string, block: string, room: string, description: string|null}
     */
    private function validated(Request $request, ?Space $space = null): array
    {
        $request->merge([
            'name' => trim((string) $request->input('name')),
            'block' => trim((string) $request->input('block')),
            'room' => trim((string) $request->input('room')),
        ]);

        $validated = $request->validate([
            'name' => [
                'required', 'string', 'max:120',
                Rule::unique('spaces')
                    ->where('block', $request->input('block'))
                    ->where('room', $request->input('room'))
                    ->ignore($space?->id),
            ],
            'block' => ['present', 'nullable', 'string', 'max:60'],
            'room' => ['present', 'nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:500'],
        ], [
            'name.required' => 'Informe o nome da sala.',
            'name.unique' => 'Já existe uma sala com este nome, bloco e identificação.',
        ]);

        return [
            'name' => $validated['name'],
            'block' => $validated['block'] ?? '',
            'room' => $validated['room'] ?? '',
            'description' => $validated['description'] ?? null,
        ];
    }
}
