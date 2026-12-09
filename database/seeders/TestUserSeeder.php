<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Creates a verified regular account from config('app.test_user'), i.e.
 * TEST_USER_NAME, TEST_USER_EMAIL and TEST_USER_PASSWORD, so the app can be
 * tried without signing up. Safe to run on every deploy: if a user with that
 * email already exists, nothing about them changes.
 *
 * No factory is used, so this works without the dev-only Faker package.
 */
class TestUserSeeder extends Seeder
{
    public function run(): void
    {
        /** @var array{name: string, email: string, password: string|null} $config */
        $config = config('app.test_user');

        if (User::query()->where('email', $config['email'])->exists()) {
            $this->command?->info('Test user already exists: '.$config['email']);

            return;
        }

        $password = $config['password'] ?: null;
        $generated = $password === null ? Str::password(20) : null;

        $user = new User;
        $user->name = $config['name'];
        $user->email = $config['email'];
        $user->password = $password ?? $generated; // hashed by the model cast
        $user->forceFill([
            'role' => UserRole::REGULAR,
            'email_verified_at' => now(),
        ])->save();

        $this->command?->info('Created test user: '.$user->email);
        if ($generated !== null) {
            $this->command?->warn("Generated password (shown once): {$generated}");
        }
    }
}
