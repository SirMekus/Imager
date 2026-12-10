<?php

namespace App\Http\Middleware;

use App\Services\Credits;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
                'can' => [
                    'viewAdminReport' => (bool) $request->user()?->can('view-admin-report'),
                    'viewAllGenerations' => (bool) $request->user()?->can('view-all-generations'),
                ],
            ],
            // Balance, reserved and available credits (nano USD), for signed-in users.
            // Admins don't generate, so they have no balance to show.
            'credits' => fn () => $request->user() && ! $request->user()->isAdmin()
                ? app(Credits::class)->summary($request->user())
                : null,
            // Full URL of the admin console (sirmekus/iwu), only for users its
            // gate lets in and only while it is enabled.
            'consoleUrl' => fn () => config('iwu.enabled') && $request->user()?->can('run-console-commands')
                ? route('iwu.index')
                : null,
            // Full URL of the log viewer (opcodesio/log-viewer), only for users
            // its viewLogViewer gate lets in and only while it is enabled.
            'logViewerUrl' => fn () => config('log-viewer.enabled') && $request->user()?->can('viewLogViewer')
                ? route('log-viewer.index')
                : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
