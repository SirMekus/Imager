<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Pricing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(Pricing::class, fn () => new Pricing(
            (int) config('services.markup_bps', 2500),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // Operators (users.role = admin; see AdminSeeder and `php artisan user:admin`) see the spend report.
        Gate::define('view-admin-report', fn (User $user): bool => $user->isAdmin());
        Gate::define('run-console-commands', fn (User $user): bool => $user->isAdmin());
        Gate::define('view-all-generations', fn (User $user): bool => $user->isAdmin());

        Gate::define('viewLogViewer', fn (User $user): bool => $user->isAdmin());
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
