<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class DeployCommandTest extends TestCase
{
    use RefreshDatabase;

    /** Laravel reads these to decide where cache files go. */
    private const CACHE_PATHS = [
        'APP_CONFIG_CACHE' => 'config.php',
        'APP_ROUTES_CACHE' => 'routes.php',
        'APP_EVENTS_CACHE' => 'events.php',
    ];

    private string $cacheDir;

    protected function setUp(): void
    {
        parent::setUp();

        // Keep optimize away from the real bootstrap/cache, or later test
        // runs and the dev server would load the cached test config.
        $this->cacheDir = storage_path('framework/testing/deploy-'.uniqid());
        File::ensureDirectoryExists($this->cacheDir);
        foreach (self::CACHE_PATHS as $key => $file) {
            $_SERVER[$key] = $_ENV[$key] = $this->cacheDir.'/'.$file;
        }
    }

    protected function tearDown(): void
    {
        foreach (array_keys(self::CACHE_PATHS) as $key) {
            unset($_SERVER[$key], $_ENV[$key]);
        }
        File::deleteDirectory($this->cacheDir);

        parent::tearDown();
    }

    public function test_it_migrates_seeds_and_caches_in_one_run(): void
    {
        config([
            'app.test_user' => ['name' => 'Tester', 'email' => 'tester@example.com', 'password' => 'tester-pass-123'],
            'app.admin' => ['name' => 'Ops', 'email' => 'ops@example.com', 'password' => 'admin-pass-123'],
        ]);

        $this->artisan('app:deploy')
            ->expectsOutputToContain('Deploy steps finished')
            ->doesntExpectOutputToContain('Skipped')
            ->assertSuccessful()
            ->run();
        $this->restoreTestApp();

        $this->assertTrue(User::query()->where('email', 'tester@example.com')->exists());
        $this->assertTrue(User::query()->where('email', 'ops@example.com')->sole()->isAdmin());
        $this->assertFileExists($this->cacheDir.'/config.php');
        $this->assertFileExists($this->cacheDir.'/routes.php');
        $this->assertFileDoesNotExist(base_path('bootstrap/cache/config.php'));
    }

    public function test_running_it_again_is_safe(): void
    {
        $this->artisan('app:deploy')->assertSuccessful()->run();
        $this->restoreTestApp();
        $this->artisan('app:deploy')->assertSuccessful()->run();
        $this->restoreTestApp();

        $this->assertSame(2, User::query()->count());
    }

    public function test_it_processes_jobs_left_on_the_database_queue(): void
    {
        dispatch(fn () => cache()->put('deploy-test-job-ran', true))->onConnection('database');
        $this->assertSame(1, $this->app['db']->table('jobs')->count());

        $this->artisan('app:deploy')->assertSuccessful()->run();
        $this->restoreTestApp();

        $this->assertSame(0, $this->app['db']->table('jobs')->count());
        $this->assertTrue($this->app['cache']->get('deploy-test-job-ran'));
    }

    /**
     * config:cache (inside optimize) boots a second app from bootstrap/app.php
     * to read fresh config, and that app makes itself the global instance.
     * In production the process ends right after, but here it would swap the
     * in-memory test database for an empty one, so point everything back.
     */
    private function restoreTestApp(): void
    {
        Container::setInstance($this->app);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->app);
        Model::setConnectionResolver($this->app['db']);
    }
}
