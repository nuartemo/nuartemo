<?php

namespace App\Http\Resources;

use App\Models\KeyMovement;
use App\Support\LocalTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin KeyMovement
 */
class MovementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'keyId' => $this->key_id,
            'reservationId' => $this->reservation_id,
            'kind' => $this->kind->value,
            'occurredAt' => LocalTime::toApi($this->occurred_at),
            'responsible' => $this->responsible?->name ?? '',
            'operator' => $this->operator?->name ?? '',
        ];
    }
}
