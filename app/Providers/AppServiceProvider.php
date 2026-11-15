<?php

namespace App\Providers;

use App\Models\User;
use App\Services\HolidayCalendar;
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
        // One holiday calendar per request (or job, or test), loaded on first use.
        $this->app->scoped(HolidayCalendar::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthorization();
    }

    /**
     * What each role may do (see App\Enums\Role). Every Livewire action that changes data
     * checks 'manage-hr' on the server, not only by hiding the button.
     */
    protected function configureAuthorization(): void
    {
        Gate::define('manage-hr', fn (User $user) => $user->role->canManage());
        Gate::define('view-salary', fn (User $user) => $user->role->canSeeSalary());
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
