<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\AdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_users_are_regular(): void
    {
        $this->assertSame(UserRole::REGULAR, User::factory()->create()->fresh()->role);
        $this->assertFalse(User::factory()->create()->isAdmin());
    }

    public function test_it_creates_a_verified_admin_from_config(): void
    {
        config(['app.admin' => ['name' => 'Ops', 'email' => 'ops@example.com', 'password' => 'secret-pass-123']]);

        $this->seed(AdminSeeder::class);

        $admin = User::query()->where('email', 'ops@example.com')->sole();
        $this->assertSame('Ops', $admin->name);
        $this->assertSame(UserRole::ADMIN, $admin->role);
        $this->assertTrue($admin->isAdmin());
        $this->assertNotNull($admin->email_verified_at);
        $this->assertTrue(Hash::check('secret-pass-123', $admin->password));
    }

    public function test_it_generates_a_password_when_none_is_configured(): void
    {
        config(['app.admin' => ['name' => 'Ops', 'email' => 'ops@example.com', 'password' => null]]);

        $this->artisan('db:seed', ['--class' => AdminSeeder::class])
            ->expectsOutputToContain('Generated password')
            ->assertSuccessful();

        $this->assertTrue(User::query()->where('email', 'ops@example.com')->sole()->isAdmin());
    }

    public function test_running_again_promotes_an_existing_user_and_keeps_their_password(): void
    {
        $user = User::factory()->create(['email' => 'ops@example.com', 'name' => 'Existing', 'password' => 'original-pass']);
        config(['app.admin' => ['name' => 'Ops', 'email' => 'ops@example.com', 'password' => null]]);

        $this->seed(AdminSeeder::class);
        $this->seed(AdminSeeder::class);

        $user->refresh();
        $this->assertSame(1, User::query()->where('email', 'ops@example.com')->count());
        $this->assertSame('Existing', $user->name);
        $this->assertTrue($user->isAdmin());
        $this->assertTrue(Hash::check('original-pass', $user->password));
    }

    public function test_promoting_never_overwrites_the_password_even_when_one_is_configured(): void
    {
        $user = User::factory()->create(['email' => 'ops@example.com', 'password' => 'original-pass']);
        config(['app.admin' => ['name' => 'Ops', 'email' => 'ops@example.com', 'password' => 'deploy-pass-123']]);

        $this->seed(AdminSeeder::class);

        $user->refresh();
        $this->assertTrue($user->isAdmin());
        $this->assertTrue(Hash::check('original-pass', $user->password));
    }

    public function test_an_existing_admin_is_left_untouched_on_later_runs(): void
    {
        config(['app.admin' => ['name' => 'Ops', 'email' => 'ops@example.com', 'password' => 'first-pass-123']]);
        $this->seed(AdminSeeder::class);
        $before = User::query()->where('email', 'ops@example.com')->sole();

        $this->travel(1)->hour();
        config(['app.admin' => ['name' => 'Renamed', 'email' => 'ops@example.com', 'password' => 'second-pass-123']]);
        $this->artisan('db:seed', ['--class' => AdminSeeder::class])
            ->expectsOutputToContain('Admin already exists')
            ->assertSuccessful();

        $after = $before->fresh();
        $this->assertSame('Ops', $after->name);
        $this->assertTrue(Hash::check('first-pass-123', $after->password));
        $this->assertEquals($before->updated_at, $after->updated_at);
    }
}
