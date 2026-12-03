<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'key_id' => ['required', 'integer', 'exists:keys,id'],
            'mode' => ['sometimes', Rule::in(['now', 'schedule'])],
            'starts_at' => ['required_unless:mode,now', 'nullable', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s'],
            'purpose' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'key_id.required' => 'Selecione uma chave.',
            'key_id.exists' => 'A chave selecionada não existe.',
            'starts_at.required_unless' => 'Informe o início da reserva.',
            'starts_at.date_format' => 'Informe um início válido.',
            'ends_at.required' => 'Informe o fim previsto.',
            'ends_at.date_format' => 'Informe um fim válido.',
            'purpose.required' => 'Informe a finalidade.',
            'purpose.max' => 'A finalidade pode ter até 255 caracteres.',
            'notes.max' => 'As observações podem ter até 500 caracteres.',
        ];
    }

    /**
     * @return array{key_id: int, mode: string, starts_at: string|null, ends_at: string, purpose: string, notes: string|null, user_id: int|null}
     */
    public function reservationData(): array
    {
        return [
            'key_id' => (int) $this->integer('key_id'),
            'mode' => $this->input('mode', 'schedule'),
            'starts_at' => $this->input('starts_at'),
            'ends_at' => $this->input('ends_at'),
            'purpose' => $this->input('purpose'),
            'notes' => $this->input('notes'),
            'user_id' => $this->filled('user_id') ? $this->integer('user_id') : null,
        ];
    }
}
