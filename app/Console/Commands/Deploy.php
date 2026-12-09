<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Everything a deploy needs, in a fixed order, as one command. Hosting jobs
 * (see app.yaml) run a single command each and don't promise an order
 * between jobs, so the steps live here instead.
 *
 * Migrations and seeding must succeed. Clearing and rebuilding the caches
 * are only optimisations, so a failure there (for example a read-only
 * bootstrap/cache folder) is reported but doesn't fail the deploy.
 */
#[Signature('app:deploy')]
#[Description('Clear caches, migrate, seed and optimise the app for a deploy')]
class Deploy extends Command
{
    public function handle(): int
    {
        // 0. Money is held in integer nano units (App\Support\Money), which
        //    overflow 32-bit PHP above about 2.14 USD, and is converted with
        //    bcmath. Refuse to deploy on a runtime that would break pricing.
        if (PHP_INT_SIZE < 8 || ! extension_loaded('bcmath')) {
            $this->error('This app needs 64-bit PHP with bcmath (on Wasmer, set php_architecture to 64-bit in the Anybuild file).');

            return self::FAILURE;
        }

        // 1. Drop cached config, routes, events and views first, so a stale
        //    cache (for example one uploaded from a dev machine) can't point
        //    the next steps at the wrong database. These are files only.
        foreach (['config:clear', 'route:clear', 'event:clear', 'view:clear'] as $command) {
            $this->optional($command);
        }

        // 2. Required: the schema, then the default accounts.
        if ($this->call('migrate', ['--force' => true]) !== self::SUCCESS) {
            return self::FAILURE;
        }
        if ($this->call('db:seed', ['--force' => true]) !== self::SUCCESS) {
            return self::FAILURE;
        }

        // 3. The cache store is the database, so it can only be cleared once
        //    migrations have created its table.
        $this->optional('cache:clear');

        // 4. Process anything left on the database queue (for example
        //    webhooks received while no worker was running). Bounded so a
        //    deploy can't hang; whatever is left waits for the next run.
        $this->optional('queue:work', [
            'connection' => 'database',
            '--stop-when-empty' => true,
            '--max-time' => 120,
            '--tries' => 3,
        ]);

        // 5. Rebuild config, route, event and view caches for this release.
        $this->optional('optimize');

        $this->info('Deploy steps finished.');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function optional(string $command, array $arguments = []): void
    {
        try {
            if ($this->call($command, $arguments) === self::SUCCESS) {
                return;
            }
            $reason = 'non-zero exit code';
        } catch (Throwable $e) {
            $reason = $e->getMessage();
        }

        $this->warn("Skipped {$command}: {$reason}");
    }
}
