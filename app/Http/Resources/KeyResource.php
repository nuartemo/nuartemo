<?php

namespace App\Http\Resources;

use App\Models\Key;
use App\Support\LocalTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Key
 */
class KeyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $rules = $this->accessRules()->toArray();
        $viewer = $request->user();

        // Estudantes não veem quem mais está autorizado a usar a chave.
        if (! $viewer?->isStaff()) {
            $rules['allowedMemberIds'] = in_array($viewer?->id, $rules['allowedMemberIds'], true)
                ? [$viewer->id]
                : [];
        }

        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description ?? '',
            'active' => $this->active,
            'spaceId' => $this->space_id,
            'rules' => $rules,
            'block' => $this->hasBlock() ? [
                'kind' => $this->block_kind,
                'reason' => $this->block_reason,
                'startsAt' => LocalTime::toApi($this->block_starts_at),
                'endsAt' => LocalTime::toApi($this->block_ends_at),
            ] : null,
        ];
    }
}
