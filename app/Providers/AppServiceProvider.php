<?php

namespace App\Providers;

use App\Models\User;
use App\View\Composers\LayoutComposer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation): void {
            logger()->warning('N+1 query: lazy loaded '.$model::class."::{$relation}");
        });
        Paginator::useTailwind();

        Password::defaults(fn () => Password::min(10)->letters()->numbers());

        if ($proxies = config('hr.trusted_proxies')) {
            TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        $this->useBuiltAssetsOnOtherDevices();
        $this->registerGates();
        $this->registerRateLimiters();

        View::composer('components.layouts.app', LayoutComposer::class);
    }

    /**
     * The Vite development server only answers on this computer. Phones and other computers on the
     * network get the files from the last "npm run build" instead, or they would see pages without styles.
     */
    private function useBuiltAssetsOnOtherDevices(): void
    {
        if (! in_array(request()->getHost(), ['localhost', '127.0.0.1'], true)) {
            Vite::useHotFile(storage_path('framework/vite-not-used.hot'));
        }
    }

    /**
     * Role-level permissions, used by route middleware (can:...) and @can in Blade.
     * Record-level checks (who may manage whom) live on User::canManage().
     */
    private function registerGates(): void
    {
        Gate::define('admin', fn (User $user) => $user->isAdmin());
        Gate::define('manager', fn (User $user) => $user->isManager());
        Gate::define('manage-shifts', fn (User $user) => $user->canManageShifts());
    }

    private function registerRateLimiters(): void
    {
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by(Str::transliterate(Str::lower($request->string('email')).'|'.$request->ip())),
            Limit::perMinute(30)->by($request->ip()),
        ]);

        RateLimiter::for('live', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('writes', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->id ?: $request->ip()));
    }
}
