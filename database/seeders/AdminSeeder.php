<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Creates (or promotes) the operator account from config('app.admin'),
 * i.e. ADMIN_NAME, ADMIN_EMAIL and ADMIN_PASSWORD. Safe to run on every
 * deploy:
 *
 * - a new user is created with ADMIN_PASSWORD, or a random password
 *   printed once when it is empty;
 * - an existing non-admin with that email is promoted, and nothing else
 *   about them changes;
 * - an existing admin is left untouched, so no write happens at all.
 *
 * The password of an existing account is never overwritten: change it
 * through the app (or the reset link), not by redeploying.
 */
class AdminSeeder extends Seeder
{
    public function run(): void
    {
        /** @var array{name: string, email: string, password: string|null} $config */
        $config = config('app.admin');

        $user = User::query()->where('email', $config['email'])->first();

        if ($user?->isAdmin()) {
            $this->command?->info('Admin already exists: '.$user->email);

            return;
        }

        if ($user !== null) {
            $user->forceFill(['role' => UserRole::ADMIN])->save();
            $this->command?->info('Promoted to admin: '.$user->email);

            return;
        }

        $password = $config['password'] ?: null;
        $generated = $password === null ? Str::password(20) : null;

        $user = new User;
        $user->name = $config['name'];
        $user->email = $config['email'];
        $user->password = $password ?? $generated; // hashed by the model cast
        $user->forceFill([
            'role' => UserRole::ADMIN,
            'email_verified_at' => now(),
        ])->save();

        $this->command?->info('Created admin: '.$user->email);
        if ($generated !== null) {
            $this->command?->warn("Generated password (shown once): {$generated}");
        }
    }
}
