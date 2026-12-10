<?php

namespace Tests\Feature;

use App\Models\ConsoleRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminConsoleTest extends TestCase
{
    use RefreshDatabase;

    private function confirmedAdmin(): User
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);

        return $admin;
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('admin.console'))->assertRedirect(route('login'));
    }

    public function test_regular_users_cannot_open_or_run_anything(): void
    {
        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()]);

        $this->get(route('admin.console'))->assertForbidden();
        $this->post(route('admin.console.run'), ['preset' => 'migrate-status'])->assertForbidden();
        $this->assertDatabaseCount('console_runs', 0);
    }

    public function test_admins_must_confirm_their_password_first(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('admin.console'))->assertRedirect(route('password.confirm'));
        $this->post(route('admin.console.run'), ['preset' => 'migrate-status'])->assertRedirect(route('password.confirm'));
        $this->assertDatabaseCount('console_runs', 0);
    }

    public function test_confirming_the_password_leads_back_to_the_console(): void
    {
        $admin = User::factory()->admin()->create(['password' => 'secret-pass-123']);
        $this->actingAs($admin);

        $this->get(route('admin.console'))->assertRedirect(route('password.confirm'));
        $this->post(route('password.confirm.store'), ['password' => 'secret-pass-123'])
            ->assertRedirect(route('admin.console'));
        $this->get(route('admin.console'))->assertOk();
    }

    public function test_the_page_lists_presets_and_recent_runs(): void
    {
        $admin = $this->confirmedAdmin();
        ConsoleRun::create(['user_id' => $admin->id, 'command' => 'about', 'exit_code' => 0, 'output' => 'ok', 'duration_ms' => 5]);

        $this->get(route('admin.console'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/Console')
                ->has('presets', 10)
                ->has('runs', 1)
                ->where('runs.0.command', 'about')
                ->where('runs.0.user', $admin->name));
    }

    public function test_a_preset_runs_and_is_recorded(): void
    {
        $admin = $this->confirmedAdmin();

        $this->post(route('admin.console.run'), ['preset' => 'migrate-status'])
            ->assertRedirect(route('admin.console'))
            ->assertInertiaFlash('toast.type', 'success');

        $run = ConsoleRun::query()->sole();
        $this->assertSame('migrate:status', $run->command);
        $this->assertSame(0, $run->exit_code);
        $this->assertSame($admin->id, $run->user_id);
        $this->assertStringContainsString('create_console_runs_table', $run->output);
    }

    public function test_a_typed_command_runs_without_its_php_artisan_prefix(): void
    {
        $this->confirmedAdmin();
        $user = User::factory()->create(['email' => 'someone@example.com']);

        $this->post(route('admin.console.run'), ['command' => '  php artisan user:admin someone@example.com '])
            ->assertRedirect(route('admin.console'));

        $this->assertTrue($user->fresh()->isAdmin());
        $run = ConsoleRun::query()->sole();
        $this->assertSame('user:admin someone@example.com', $run->command);
        $this->assertSame(0, $run->exit_code);
    }

    public function test_a_failing_command_is_recorded_with_its_exit_code(): void
    {
        $this->confirmedAdmin();

        $this->post(route('admin.console.run'), ['command' => 'user:admin nobody@example.com'])
            ->assertRedirect(route('admin.console'))
            ->assertInertiaFlash('toast.type', 'error');

        $run = ConsoleRun::query()->sole();
        $this->assertSame(1, $run->exit_code);
        $this->assertStringContainsString('No user with that email', $run->output);
    }

    /** @return array<string, array{string}> */
    public static function refusedCommands(): array
    {
        return [
            'wipes data' => ['db:wipe --force'],
            'drops tables' => ['migrate:fresh --force'],
            'interactive' => ['tinker'],
            'never ends' => ['queue:work'],
            'blocked prefix' => ['make:model Foo'],
            'takes the site down' => ['down'],
            'unknown' => ['does-not-exist'],
            'empty' => ['php artisan '],
            'two lines' => ["about\nabout"],
        ];
    }

    #[DataProvider('refusedCommands')]
    public function test_dangerous_or_invalid_commands_are_refused(string $command): void
    {
        $this->confirmedAdmin();

        $this->post(route('admin.console.run'), ['command' => $command])
            ->assertSessionHasErrors('command');

        $this->assertDatabaseCount('console_runs', 0);
        $this->assertDatabaseHas('migrations', ['migration' => '2026_12_10_090000_create_console_runs_table']);
    }

    public function test_unknown_presets_are_rejected(): void
    {
        $this->confirmedAdmin();

        $this->post(route('admin.console.run'), ['preset' => 'wipe-everything'])
            ->assertSessionHasErrors('preset');
        $this->assertDatabaseCount('console_runs', 0);
    }

    /** Puts the database back to before the console_runs migration ran. */
    private function withoutConsoleRunsTable(): void
    {
        Schema::drop('console_runs');
        DB::table('migrations')->where('migration', '2026_12_10_090000_create_console_runs_table')->delete();
    }

    public function test_the_page_works_before_its_table_exists(): void
    {
        $this->confirmedAdmin();
        $this->withoutConsoleRunsTable();

        $this->get(route('admin.console'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('recording', false)
                ->has('runs', 0));
    }

    public function test_without_the_table_the_latest_output_is_still_shown_once(): void
    {
        $this->confirmedAdmin();
        $this->withoutConsoleRunsTable();

        $this->post(route('admin.console.run'), ['preset' => 'about'])
            ->assertRedirect(route('admin.console'));

        $this->get(route('admin.console'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('runs', 1)
                ->where('runs.0.id', null)
                ->where('runs.0.command', 'about')
                ->where('runs.0.exit_code', 0));
        $this->get(route('admin.console'))
            ->assertInertia(fn (Assert $page) => $page->has('runs', 0));
    }

    public function test_running_migrations_from_the_page_creates_the_table_and_records_itself(): void
    {
        $this->confirmedAdmin();
        $this->withoutConsoleRunsTable();

        $this->post(route('admin.console.run'), ['preset' => 'migrate'])
            ->assertRedirect(route('admin.console'));

        $this->assertTrue(Schema::hasTable('console_runs'));
        $run = ConsoleRun::query()->sole();
        $this->assertSame('migrate --force', $run->command);
        $this->assertSame(0, $run->exit_code);
        $this->get(route('admin.console'))
            ->assertInertia(fn (Assert $page) => $page->where('recording', true)->has('runs', 1));
    }

    public function test_optimize_does_not_break_the_rest_of_the_request(): void
    {
        // optimize boots a second app to cache config. Send its files to a
        // temporary folder, as in DeployCommandTest, and check the run is
        // still saved and the admin stays logged in afterwards.
        $dir = storage_path('framework/testing/console-'.uniqid());
        File::ensureDirectoryExists($dir);
        $keys = ['APP_CONFIG_CACHE' => 'config.php', 'APP_ROUTES_CACHE' => 'routes.php', 'APP_EVENTS_CACHE' => 'events.php'];
        foreach ($keys as $key => $file) {
            $_SERVER[$key] = $_ENV[$key] = "{$dir}/{$file}";
        }

        try {
            $this->confirmedAdmin();

            $this->post(route('admin.console.run'), ['preset' => 'optimize'])
                ->assertRedirect(route('admin.console'));

            $this->assertSame(0, ConsoleRun::query()->sole()->exit_code);
            $this->assertFileExists("{$dir}/config.php");
            $this->get(route('admin.console'))->assertOk();
        } finally {
            foreach (array_keys($keys) as $key) {
                unset($_SERVER[$key], $_ENV[$key]);
            }
            File::deleteDirectory($dir);
        }
    }
}
