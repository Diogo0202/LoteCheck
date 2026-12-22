<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Auth\Papel;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nome' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'papel' => Papel::Analista,
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function analista(): static
    {
        return $this->state(fn (array $attributes) => ['papel' => Papel::Analista]);
    }

    public function gestor(): static
    {
        return $this->state(fn (array $attributes) => ['papel' => Papel::Gestor]);
    }
}
