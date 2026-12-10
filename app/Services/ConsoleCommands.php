<?php

namespace App\Services;

use App\Models\ConsoleRun;
use App\Models\User;
use Illuminate\Container\Container;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

/**
 * Runs artisan commands for the admin console page, for hosts with no shell
 * access (such as Wasmer's hobby plan). Only artisan commands can run, never
 * shell commands, and every run is recorded in console_runs.
 *
 * Commands run inside a web request, so anything that never ends, waits
 * for input, or would wipe data or take the site down is refused.
 */
class ConsoleCommands
{
    /**
     * One-click commands shown on the page. "confirm" asks the admin to
     * confirm first, for commands that change data.
     *
     * @var array<string, array{group: string, label: string, description: string, command: string, confirm: bool}>
     */
    private const PRESETS = [
        'sync-generations' => [
            'group' => 'Generations',
            'label' => 'Sync generations',
            'description' => 'Ask Pixelforge about generations with no news for over a minute, and re-queue image downloads that never finished.',
            'command' => 'generations:sync',
            'confirm' => false,
        ],
        'process-queue' => [
            'group' => 'Queue',
            'label' => 'Process queued jobs',
            'description' => 'Work through waiting webhooks and image downloads, then stop. Stops taking new jobs after 50 seconds.',
            'command' => 'queue:work database --stop-when-empty --max-time=50 --tries=3',
            'confirm' => false,
        ],
        'failed-jobs' => [
            'group' => 'Queue',
            'label' => 'List failed jobs',
            'description' => 'Show jobs that failed after all their attempts.',
            'command' => 'queue:failed',
            'confirm' => false,
        ],
        'retry-failed' => [
            'group' => 'Queue',
            'label' => 'Retry failed jobs',
            'description' => 'Put every failed job back on the queue. Run "Process queued jobs" afterwards. Processing is idempotent.',
            'command' => 'queue:retry all',
            'confirm' => true,
        ],
        'migrate-status' => [
            'group' => 'Database',
            'label' => 'Migration status',
            'description' => 'List migrations and whether each has run.',
            'command' => 'migrate:status',
            'confirm' => false,
        ],
        'migrate' => [
            'group' => 'Database',
            'label' => 'Run migrations',
            'description' => 'Apply migrations that have not run yet.',
            'command' => 'migrate --force',
            'confirm' => true,
        ],
        'seed' => [
            'group' => 'Database',
            'label' => 'Seed accounts',
            'description' => 'Create the test user and the admin if they are missing. Existing accounts are not changed.',
            'command' => 'db:seed --force',
            'confirm' => true,
        ],
        'clear-caches' => [
            'group' => 'Caches',
            'label' => 'Clear caches',
            'description' => 'Clear the application cache and cached config, routes, events and views.',
            'command' => 'optimize:clear',
            'confirm' => false,
        ],
        'optimize' => [
            'group' => 'Caches',
            'label' => 'Optimize',
            'description' => 'Cache config, routes, events and views for faster requests.',
            'command' => 'optimize',
            'confirm' => false,
        ],
        'about' => [
            'group' => 'App',
            'label' => 'About',
            'description' => 'Show the environment, drivers and cache status.',
            'command' => 'about',
            'confirm' => false,
        ],
    ];

    /**
     * Commands that are refused when typed in by hand, with the reason
     * shown to the admin. A key ending in ":" blocks every command with that
     * prefix.
     *
     * @var array<string, string>
     */
    private const BLOCKED = [
        'db:wipe' => 'it deletes every table.',
        'migrate:fresh' => 'it deletes every table.',
        'migrate:refresh' => 'it rolls back every migration, deleting data.',
        'migrate:reset' => 'it rolls back every migration, deleting data.',
        'migrate:rollback' => 'it can drop tables and lose data.',
        'down' => 'it takes the site down, including this page, so it could not be brought back up.',
        'key:generate' => 'it replaces APP_KEY, which logs everyone out and breaks encrypted data.',
        'tinker' => 'it is interactive and can run any PHP code.',
        'db' => 'it opens an interactive database client.',
        'serve' => 'it never ends.',
        'pail' => 'it never ends.',
        'schedule:work' => 'it never ends.',
        'queue:work' => 'it never ends on its own. Use "Process queued jobs" instead.',
        'queue:listen' => 'it never ends.',
        'env:' => 'it reads or writes secrets.',
        'make:' => 'it writes source files, which do nothing on a deployed app.',
        'install:' => 'it changes the project setup.',
        'vendor:publish' => 'it writes files into the project.',
    ];

    /** Longest output kept, so a chatty command can't fill the table. */
    private const MAX_OUTPUT = 65_536;

    public function __construct(private readonly Application $app) {}

    /**
     * @return list<array{key: string, group: string, label: string, description: string, command: string, confirm: bool}>
     */
    public function presets(): array
    {
        $presets = [];
        foreach (self::PRESETS as $key => $preset) {
            $presets[] = ['key' => $key, ...$preset];
        }

        return $presets;
    }

    public function runPreset(string $key, ?User $user): ConsoleRun
    {
        $preset = self::PRESETS[$key] ?? throw new InvalidArgumentException('Unknown command.');

        return $this->run($preset['command'], $user);
    }

    /**
     * Runs a command typed by an admin, such as "user:admin a@b.c" or
     * "php artisan route:list". Throws InvalidArgumentException, with a
     * message for the admin, when the command isn't allowed.
     */
    public function runCustom(string $line, ?User $user): ConsoleRun
    {
        return $this->run($this->check($line), $user);
    }

    /**
     * Normalises a typed command and checks it may run. Returns it without
     * any "php artisan" prefix.
     */
    public function check(string $line): string
    {
        $line = trim((string) preg_replace('/^\s*(php\s+)?artisan\s+/i', '', $line));
        if ($line === '') {
            throw new InvalidArgumentException('Type an artisan command, such as route:list.');
        }
        if (preg_match('/[\r\n]/', $line)) {
            throw new InvalidArgumentException('Run one command at a time.');
        }

        try {
            $name = (new StringInput($line))->getFirstArgument();
        } catch (Throwable) {
            throw new InvalidArgumentException('That command could not be read. Check its quotes.');
        }
        if (! is_string($name) || $name === '') {
            throw new InvalidArgumentException('Start with the command name, such as route:list.');
        }

        $commands = $this->app->make(Kernel::class)->all();
        $command = $commands[$name] ?? null;
        if ($command === null) {
            throw new InvalidArgumentException("There is no artisan command called {$name}.");
        }

        // Check the real name too, so an alias can't get round the list.
        foreach (array_unique([$name, (string) $command->getName()]) as $candidate) {
            foreach (self::BLOCKED as $blocked => $reason) {
                $matches = str_ends_with($blocked, ':')
                    ? str_starts_with($candidate, $blocked)
                    : $candidate === $blocked;
                if ($matches) {
                    throw new InvalidArgumentException("{$candidate} can't be run from this page: {$reason}");
                }
            }
        }

        return $line;
    }

    private function run(string $line, ?User $user): ConsoleRun
    {
        $app = $this->app;
        $output = new BufferedOutput;
        $started = hrtime(true);

        try {
            // Never wait for input: there is no terminal to answer from.
            // Confirmations take their default, which is usually "no".
            $exitCode = $app->make(Kernel::class)->call($line.' --no-interaction', [], $output);
        } catch (Throwable $e) {
            $exitCode = 1;
            $output->writeln(get_class($e).': '.$e->getMessage());
        } finally {
            $this->restoreApplication($app);
        }

        $text = $output->fetch();
        if (strlen($text) > self::MAX_OUTPUT) {
            $text = Str::limit($text, self::MAX_OUTPUT, "\n… output cut at 64 KB");
        }

        $run = new ConsoleRun([
            'user_id' => $user?->id,
            'command' => Str::limit($line, 500, ''),
            'exit_code' => $exitCode,
            'output' => $text === '' ? '(no output)' : $text,
            'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
        ]);

        // Until migrations have run there is nowhere to record the run, and
        // that is exactly when this page is needed most. Checked after the
        // command, so running the migrations records itself.
        if (self::canRecord()) {
            $run->save();
        }

        return $run;
    }

    /** Whether the console_runs table exists yet. */
    public static function canRecord(): bool
    {
        return Schema::hasTable((new ConsoleRun)->getTable());
    }

    /**
     * config:cache (inside optimize) boots a second app from bootstrap/app.php
     * to read fresh config, and that app makes itself the global instance.
     * The rest of this request still needs the original app: its session,
     * logged-in user and database connection.
     */
    private function restoreApplication(Application $app): void
    {
        Container::setInstance($app);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);
        Model::setConnectionResolver($app->make(ConnectionResolverInterface::class));
    }
}
