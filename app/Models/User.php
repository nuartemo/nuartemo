<?php

namespace App\Models;

use App\Enums\AccessStatus;
use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * @property Role $role
 * @property AccessStatus $access_status
 */
#[Fillable(['name', 'email', 'password', 'suap_identifier', 'role', 'access_status', 'suspended_until'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** @var array<string, mixed> */
    protected $attributes = [
        'role' => 'estudante',
        'access_status' => 'active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'access_status' => AccessStatus::class,
            'suspended_until' => 'datetime',
        ];
    }

    /**
     * Situação efetiva: suspensão temporária vencida volta a ser acesso ativo.
     */
    public function effectiveAccessStatus(): AccessStatus
    {
        if ($this->access_status === AccessStatus::Suspended
            && $this->suspended_until !== null
            && $this->suspended_until->isPast()) {
            return AccessStatus::Active;
        }

        return $this->access_status;
    }

    public function hasActiveAccess(): bool
    {
        return $this->effectiveAccessStatus() === AccessStatus::Active;
    }

    public function isStaff(): bool
    {
        return $this->hasActiveAccess() && $this->role->isStaff();
    }

    public function isManager(): bool
    {
        return $this->hasActiveAccess() && $this->role->isManager();
    }

    public function isAdmin(): bool
    {
        return $this->hasActiveAccess() && $this->role === Role::Admin;
    }

    /**
     * Usuários com acesso ativo agora (suspensões vencidas contam como ativas).
     *
     * @param  Builder<User>  $query
     */
    public function scopeWithActiveAccess(Builder $query): void
    {
        $query->where(function (Builder $query): void {
            $query->where('access_status', AccessStatus::Active->value)
                ->orWhere(function (Builder $query): void {
                    $query->where('access_status', AccessStatus::Suspended->value)
                        ->whereNotNull('suspended_until')
                        ->where('suspended_until', '<=', now());
                });
        });
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }
}
