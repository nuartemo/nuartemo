<?php

namespace App\Http\Resources;

use App\Models\Reservation;
use App\Support\LocalTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Reservation
 */
class ReservationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $staff = (bool) $request->user()?->isStaff();

        if (! $staff && $this->user_id !== $request->user()?->id) {
            return $this->occupancyOnly();
        }

        return [
            'id' => $this->id,
            'keyId' => $this->key_id,
            'operatorId' => $this->user_id,
            'registration' => $this->user?->suap_identifier ?? '',
            'borrower' => $this->user?->name ?? '',
            'startsAt' => LocalTime::toApi($this->starts_at),
            'endsAt' => LocalTime::toApi($this->ends_at),
            'status' => $this->status->value,
            'statusLabel' => $this->status->label(),
            'purpose' => $this->purpose,
            'notes' => $this->notes ?? '',
            'returnNotes' => $this->return_notes ?? '',
            'decisionReason' => $this->decision_reason,
            'decidedAt' => LocalTime::toApi($this->approved_at),
            'checkedOutAt' => LocalTime::toApi($this->checked_out_at),
            'returnedAt' => LocalTime::toApi($this->returned_at),
            'cancelledAt' => LocalTime::toApi($this->cancelled_at),
            'cancelReason' => $this->cancel_reason,
            'createdBy' => $this->when($staff, $this->created_by),
            'decidedBy' => $this->when($staff, $this->approved_by),
            'checkedOutBy' => $this->when($staff, $this->checked_out_by),
            'returnedBy' => $this->when($staff, $this->returned_by),
        ];
    }

    /**
     * Ocupação de terceiros para quem não é da equipe: só período e situação.
     *
     * @return array<string, mixed>
     */
    private function occupancyOnly(): array
    {
        return [
            'id' => $this->id,
            'keyId' => $this->key_id,
            'operatorId' => 0,
            'registration' => '',
            'borrower' => 'Ocupado',
            'startsAt' => LocalTime::toApi($this->starts_at),
            'endsAt' => LocalTime::toApi($this->ends_at),
            'status' => $this->status->value,
            'statusLabel' => $this->status->label(),
            'purpose' => '',
            'notes' => '',
            'returnNotes' => '',
            'decisionReason' => null,
            'decidedAt' => null,
            'checkedOutAt' => LocalTime::toApi($this->checked_out_at),
            'returnedAt' => null,
            'cancelledAt' => null,
            'cancelReason' => null,
        ];
    }
}
