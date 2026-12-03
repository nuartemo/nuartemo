<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property ReservationStatus $status
 */
class Reservation extends Model
{
    use HasFactory;

    protected $table = 'reservations';

    /** @var list<string> */
    protected $fillable = [
        'starts_at',
        'ends_at',
        'status',
        'purpose',
        'notes',
        'user_id',
        'key_id',
        'created_by',
        'approved_by',
        'approved_at',
        'decision_reason',
        'checked_out_at',
        'checked_out_by',
        'returned_at',
        'returned_by',
        'return_notes',
        'cancelled_by',
        'cancelled_at',
        'cancel_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'status' => ReservationStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'approved_by' => 'integer',
            'approved_at' => 'datetime',
            'checked_out_at' => 'datetime',
            'returned_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'user_id' => 'integer',
            'key_id' => 'integer',
            'created_by' => 'integer',
        ];
    }

    /**
     * Responsável pelo uso da chave.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Key, $this>
     */
    public function key(): BelongsTo
    {
        return $this->belongsTo(Key::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return HasMany<KeyMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(KeyMovement::class);
    }

    /**
     * Reservas que ocupam a sala da chave (ou a própria chave, se ela não tem sala)
     * e se sobrepõem ao intervalo. Intervalos adjacentes não conflitam.
     *
     * @param  Builder<Reservation>  $query
     */
    public function scopeConflictingWith(Builder $query, Key $key, \DateTimeInterface $startsAt, \DateTimeInterface $endsAt): void
    {
        $query->whereIn('status', ReservationStatus::occupyingValues())
            ->where('starts_at', '<', $endsAt)
            ->where(function (Builder $query) use ($startsAt): void {
                // Retirada aberta continua ocupando até a devolução, mesmo atrasada.
                $query->where('ends_at', '>', $startsAt)
                    ->orWhere('status', ReservationStatus::CheckedOut->value);
            })
            ->where(function (Builder $query) use ($key): void {
                if ($key->space_id !== null) {
                    $query->whereIn('key_id', Key::query()->select('id')->where('space_id', $key->space_id));
                } else {
                    $query->where('key_id', $key->id);
                }
            });
    }
}
