<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\TestUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TestUserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_verified_regular_user_from_config(): void
    {
        config(['app.test_user' => ['name' => 'Tester', 'email' => 'tester@example.com', 'password' => 'tester-pass-123']]);

        $this->seed(TestUserSeeder::class);

        $user = User::query()->where('email', 'tester@example.com')->sole();
        $this->assertSame('Tester', $user->name);
        $this->assertSame(UserRole::REGULAR, $user->role);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check('tester-pass-123', $user->password));
    }

    public function test_it_generates_a_password_when_none_is_configured(): void
    {
        config(['app.test_user' => ['name' => 'Tester', 'email' => 'tester@example.com', 'password' => null]]);

        $this->artisan('db:seed', ['--class' => TestUserSeeder::class])
            ->expectsOutputToContain('Generated password')
            ->assertSuccessful();

        $this->assertTrue(User::query()->where('email', 'tester@example.com')->exists());
    }

    public function test_an_existing_user_is_left_untouched(): void
    {
        $user = User::factory()->create(['email' => 'tester@example.com', 'name' => 'Existing', 'password' => 'original-pass']);
        config(['app.test_user' => ['name' => 'Tester', 'email' => 'tester@example.com', 'password' => 'new-pass-123']]);

        $this->seed(TestUserSeeder::class);

        $user->refresh();
        $this->assertSame(1, User::query()->where('email', 'tester@example.com')->count());
        $this->assertSame('Existing', $user->name);
        $this->assertTrue(Hash::check('original-pass', $user->password));
    }

    public function test_database_seeder_creates_both_accounts_and_can_run_twice(): void
    {
        config([
            'app.test_user' => ['name' => 'Tester', 'email' => 'tester@example.com', 'password' => 'tester-pass-123'],
            'app.admin' => ['name' => 'Ops', 'email' => 'ops@example.com', 'password' => 'admin-pass-123'],
        ]);

        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(2, User::query()->count());
        $this->assertFalse(User::query()->where('email', 'tester@example.com')->sole()->isAdmin());
        $this->assertTrue(User::query()->where('email', 'ops@example.com')->sole()->isAdmin());
    }
}
