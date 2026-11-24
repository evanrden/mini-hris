<?php

namespace App\Providers;

use App\Models\User;
use App\Services\HolidayCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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

        // Payroll files and payslip PDFs: counted per person and per kind of file, so printing
        // 40 payslips doesn't block the bank file (a plain throttle:20,1 shares one count).
        RateLimiter::for('payroll-files', fn (Request $request) => Limit::perMinute(60)
            ->by($request->user()?->id.'|'.$request->route()?->getName().'|'.$request->route('kind')));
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
