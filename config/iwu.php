<?php

use App\Http\Middleware\LeaveInertia;

/*
 * The admin console (sirmekus/iwu). Only the settings that differ from the
 * package's defaults are here; the rest are in vendor/sirmekus/iwu/config/iwu.php.
 */
return [

    'path' => 'admin/console',

    // The console isn't an Inertia page, so Inertia visits to it (such as the
    // redirect after confirming a password) must become full page loads.
    'middleware' => ['web', LeaveInertia::class, 'auth'],

    // Defined in AppServiceProvider: admins only.
    'gate' => 'run-console-commands',

    'presets' => [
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
    ],

    'links' => [
        ['label' => 'Admin report', 'route' => 'admin.report'],
    ],

];
