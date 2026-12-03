<?php

namespace Database\Factories;

use App\Enums\AccessStatus;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'suap_identifier' => strtoupper(fake()->unique()->bothify('##########')),
            'role' => Role::Estudante,
            'access_status' => AccessStatus::Active,
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function role(Role $role): static
    {
        return $this->state(fn (array $attributes) => ['role' => $role]);
    }

    public function bolsista(): static
    {
        return $this->role(Role::Bolsista);
    }

    public function supervisor(): static
    {
        return $this->role(Role::Supervisor);
    }

    public function admin(): static
    {
        return $this->role(Role::Admin);
    }

    public function suspended(?\DateTimeInterface $until = null): static
    {
        return $this->state(fn (array $attributes) => [
            'access_status' => AccessStatus::Suspended,
            'suspended_until' => $until,
        ]);
    }

    public function revoked(): static
    {
        return $this->state(fn (array $attributes) => ['access_status' => AccessStatus::Revoked]);
    }
}
