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
        // In demo mode the IP is part of the key: everyone is logged in as the same user there,
        // so one visitor would otherwise block the downloads for all (review 7, security M1).
        RateLimiter::for('payroll-files', fn (Request $request) => self::withDemoCeiling(
            Limit::perMinute(60)->by($request->user()?->id.'|'.(config('hris.demo') ? $request->ip() : '').'|'
                .$request->route()?->getName().'|'.$request->route('kind')),
            'payroll-files', 600,
        ));

        // Exports and other throttled routes, same reason: with a shared demo login the default
        // "per user" key is one bucket for every visitor.
        RateLimiter::for('exports', fn (Request $request) => self::withDemoCeiling(
            Limit::perMinute(20)->by($request->user()?->id.'|'.(config('hris.demo') ? $request->ip() : '')),
            'exports', 200,
        ));

        // Every Livewire action goes through one POST route that had no limit at all, so a script
        // could create employees or holidays as fast as the server allows (review 7, security M1).
        // 300 a minute per IP is far above normal use (a live filter sends one per keystroke).
        // The limit is applied by ThrottleLivewireUpdates in the web group, because Livewire's own
        // default update route is registered without it (review 8, security H2).
        RateLimiter::for('livewire-updates', fn (Request $request) => self::withDemoCeiling(
            Limit::perMinute(300)->by($request->ip()),
            'livewire-updates', 3000,
        ));
    }

    /**
     * On a public demo, add one shared ceiling on top of the per-visitor limit.
     *
     * A demo visitor is told apart by IP, and behind a platform proxy that IP comes from an
     * X-Forwarded-For header the visitor writes themselves, so rotating it walks around a
     * per-visitor limit entirely (review 8, security H1). The ceiling is far above what the demo
     * company needs, and it does not exist on a real install, where the key is the real user.
     *
     * @return Limit|array<int, Limit>
     */
    protected static function withDemoCeiling(Limit $limit, string $name, int $perMinute): Limit|array
    {
        return config('hris.demo')
            ? [$limit, Limit::perMinute($perMinute)->by('demo-ceiling|'.$name)]
            : $limit;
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
