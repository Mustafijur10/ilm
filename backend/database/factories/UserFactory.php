<?php

namespace Database\Factories;

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Enums\Role;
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

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '+88017'.fake()->unique()->numerify('########'),
            'phone_verified_at' => now(),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('password1'),
            'remember_token' => Str::random(10),
            'status' => AccountStatus::Active,
            'approved_at' => now(),
            'password_set_at' => now(),
            'locale' => 'en',
        ];
    }

    public function pending(): static
    {
        return $this->state(['status' => AccountStatus::PendingReview, 'approved_at' => null]);
    }

    public function withRole(Role $role): static
    {
        return $this->afterCreating(fn (User $user) => $user->assignRole($role)->refresh());
    }
}
