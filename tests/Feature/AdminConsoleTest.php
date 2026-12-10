<?php

namespace Tests\Feature;

use App\Models\User;
use Emmy\Iwu\CommandRunner;
use Emmy\Iwu\Models\CommandRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * How this app sets up the sirmekus/iwu console: where it lives, who gets in
 * and what it offers. The package tests running commands itself.
 */
class AdminConsoleTest extends TestCase
{
    use RefreshDatabase;

    private function confirmedAdmin(): User
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);

        return $admin;
    }

    public function test_it_lives_under_admin(): void
    {
        $this->assertSame(url('admin/console'), route('iwu.index'));
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('iwu.index'))->assertRedirect(route('login'));
    }

    public function test_regular_users_cannot_open_or_run_anything(): void
    {
        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()]);

        $this->get(route('iwu.index'))->assertForbidden();
        $this->post(route('iwu.run'), ['preset' => 'migrate-status'])->assertForbidden();
        $this->assertDatabaseCount('iwu_runs', 0);
    }

    public function test_admins_must_confirm_their_password_first(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('iwu.index'))->assertRedirect(route('password.confirm'));
        $this->post(route('iwu.run'), ['preset' => 'migrate-status'])->assertRedirect(route('password.confirm'));
        $this->assertDatabaseCount('iwu_runs', 0);
    }

    public function test_confirming_the_password_leads_back_to_the_console(): void
    {
        $this->actingAs(User::factory()->admin()->create(['password' => 'secret-pass-123']));

        $this->get(route('iwu.index'))->assertRedirect(route('password.confirm'));
        $this->post(route('password.confirm.store'), ['password' => 'secret-pass-123'])
            ->assertRedirect(route('iwu.index'));

        // The confirmation form is an Inertia page, so its redirect is
        // followed as an Inertia visit and must become a full page load.
        $this->get(route('iwu.index'), ['X-Inertia' => 'true'])
            ->assertConflict()
            ->assertHeader('X-Inertia-Location', route('iwu.index'));
        $this->flushHeaders()->get(route('iwu.index'))->assertOk()->assertViewIs('iwu::app');
    }

    public function test_it_offers_the_apps_own_commands(): void
    {
        $presets = array_column(app(CommandRunner::class)->presets(), 'command', 'key');

        $this->assertCount(10, $presets);
        $this->assertSame('generations:sync', $presets['sync-generations']);
        $this->assertSame('db:seed --force', $presets['seed']);
        $this->assertStringStartsWith('queue:work database ', $presets['process-queue']);
    }

    public function test_a_preset_runs_and_is_recorded(): void
    {
        $admin = $this->confirmedAdmin();

        $this->post(route('iwu.run'), ['preset' => 'sync-generations'])->assertRedirect(route('iwu.index'));

        $run = CommandRun::query()->sole();
        $this->assertSame('generations:sync', $run->command);
        $this->assertSame(0, $run->exit_code);
        $this->assertSame((string) $admin->id, $run->user_id);
        $this->assertSame($admin->name, $run->user_name);
    }

    public function test_dangerous_commands_are_refused(): void
    {
        $this->confirmedAdmin();

        foreach (['db:wipe --force', 'migrate:fresh --force', 'tinker', 'queue:work', 'down'] as $command) {
            $this->post(route('iwu.run'), ['command' => $command])->assertSessionHasErrors('command');
        }

        $this->assertDatabaseCount('iwu_runs', 0);
    }

    public function test_only_admins_get_the_console_link(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.report'))
            ->assertInertia(fn ($page) => $page->where('consoleUrl', route('iwu.index')));
        $this->actingAs(User::factory()->create())->get(route('generations.create'))
            ->assertInertia(fn ($page) => $page->where('consoleUrl', null));
    }

    public function test_earlier_history_is_moved_to_the_package(): void
    {
        $admin = User::factory()->admin()->create();
        $migration = require database_path('migrations/2026_12_10_140000_move_console_runs_to_iwu.php');
        $migration->down();
        DB::table('console_runs')->insert([
            ['user_id' => $admin->id, 'command' => 'about', 'exit_code' => 0, 'output' => 'ok', 'duration_ms' => 5, 'created_at' => '2026-12-01 10:00:00', 'updated_at' => '2026-12-01 10:00:00'],
            ['user_id' => null, 'command' => 'migrate --force', 'exit_code' => 1, 'output' => 'no', 'duration_ms' => 9, 'created_at' => '2026-12-02 10:00:00', 'updated_at' => '2026-12-02 10:00:00'],
        ]);

        $migration->up();

        $this->assertFalse(Schema::hasTable('console_runs'));
        $this->assertDatabaseCount('iwu_runs', 2);
        $this->assertDatabaseHas('iwu_runs', ['user_id' => (string) $admin->id, 'user_name' => $admin->name, 'command' => 'about', 'created_at' => '2026-12-01 10:00:00']);
        $this->assertDatabaseHas('iwu_runs', ['user_id' => null, 'user_name' => null, 'command' => 'migrate --force', 'exit_code' => 1]);
    }
}
