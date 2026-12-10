<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Credits;
use App\Support\Money;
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
        ];
    }

    /**
     * Give the user bought credits (through the ledger, like a real purchase).
     *
     * @param  numeric-string  $dollars
     */
    public function withCredits(string $dollars = '10.00'): static
    {
        return $this->afterCreating(function (User $user) use ($dollars) {
            app(Credits::class)->purchase($user, Money::toNano($dollars), (string) Str::uuid());
            $user->refresh();
        });
    }

    /**
     * Operator who can see the admin report.
     */
    public function admin(): static
    {
        return $this->state(fn (array $attributes) => ['role' => UserRole::ADMIN]);
    }
}
