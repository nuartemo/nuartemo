<?php

namespace App\Models;

use App\Support\AccessRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Key extends Model
{
    use HasFactory;

    protected $table = 'keys';

    /** @var list<string> */
    protected $fillable = [
        'code',
        'name',
        'description',
        'active',
        'space_id',
        'rules',
        'block_kind',
        'block_reason',
        'block_starts_at',
        'block_ends_at',
        'archived_at',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'active' => 'boolean',
            'space_id' => 'integer',
            'rules' => 'array',
            'block_starts_at' => 'datetime',
            'block_ends_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Space, $this>
     */
    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /**
     * @return HasMany<KeyMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(KeyMovement::class);
    }

    /**
     * @param  Builder<Key>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }

    public function accessRules(): AccessRules
    {
        return AccessRules::fromArray($this->rules ?? []);
    }

    public function hasBlock(): bool
    {
        return $this->block_kind !== null;
    }

    /**
     * Indica se o bloqueio atinge algum instante do intervalo [início, fim).
     */
    public function isBlockedDuring(\DateTimeInterface $startsAt, \DateTimeInterface $endsAt): bool
    {
        if ($this->block_kind === 'permanent') {
            return true;
        }

        if ($this->block_kind !== 'temporary' || ! $this->block_starts_at || ! $this->block_ends_at) {
            return false;
        }

        return $startsAt < $this->block_ends_at && $endsAt > $this->block_starts_at;
    }
}
