<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Creates (or promotes) the operator account from config('app.admin'),
 * i.e. ADMIN_NAME, ADMIN_EMAIL and ADMIN_PASSWORD. Safe to run again:
 *
 * - an existing user with that email is promoted, keeping their password
 *   unless ADMIN_PASSWORD is set;
 * - a new user with no ADMIN_PASSWORD gets a random one, printed once.
 */
class AdminSeeder extends Seeder
{
    public function run(): void
    {
        /** @var array{name: string, email: string, password: string|null} $config */
        $config = config('app.admin');

        $user = User::query()->firstOrNew(['email' => $config['email']]);
        $created = ! $user->exists;

        $password = $config['password'] ?: null;
        $generated = null;
        if ($created && $password === null) {
            $password = $generated = Str::password(20);
        }

        if ($created) {
            $user->name = $config['name'];
        }
        if ($password !== null) {
            $user->password = $password; // hashed by the model cast
        }

        $user->forceFill([
            'role' => UserRole::ADMIN,
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        $this->command?->info(($created ? 'Created' : 'Promoted').' admin: '.$user->email);
        if ($generated !== null) {
            $this->command?->warn("Generated password (shown once): {$generated}");
        }
    }
}
