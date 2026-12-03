<?php

namespace App\Http\Resources;

use App\Models\User;
use App\Support\LocalTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Exposição mínima de dados pessoais: sem e-mail.
 *
 * @mixin User
 */
class TeamMemberResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'registration' => $this->suap_identifier ?? '',
            'photoUrl' => null,
            'role' => $this->role->value,
            'roleLabel' => $this->role->label(),
            'status' => $this->effectiveAccessStatus()->value,
            'suspendedUntil' => LocalTime::toApi($this->suspended_until),
            'shift' => '',
        ];
    }
}
