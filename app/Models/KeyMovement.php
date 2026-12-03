<?php

namespace App\Models;

use App\Enums\MovementKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Movimento físico da chave, separado da autorização de uso (reserva).
 */
class KeyMovement extends Model
{
    /** @var list<string> */
    protected $fillable = ['key_id', 'reservation_id', 'kind', 'occurred_at', 'responsible_id', 'operator_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => MovementKind::class,
            'occurred_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Key, $this>
     */
    public function key(): BelongsTo
    {
        return $this->belongsTo(Key::class);
    }

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_id');
    }
}
