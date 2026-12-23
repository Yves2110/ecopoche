<?php

namespace App\Providers;

use Carbon\Carbon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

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
        Carbon::setLocale('fr');
        setlocale(LC_TIME, 'fr_FR.UTF-8', 'fr_FR', 'fr');

        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // Login : 5 tentatives/minute par IP+email, 20/minute par IP seule
        RateLimiter::for('login', function (Request $request) {
            return [
                Limit::perMinute(5)->by($request->input('email').'|'.$request->ip()),
                Limit::perMinute(20)->by($request->ip()),
            ];
        });

        // Mutations profil : 10/minute par utilisateur
        RateLimiter::for('profil', function (Request $request) {
            return Limit::perMinute(10)->by(optional($request->user())->id ?: $request->ip());
        });

        // Administration : 30/minute par utilisateur
        RateLimiter::for('admin', function (Request $request) {
            return Limit::perMinute(30)->by(optional($request->user())->id ?: $request->ip());
        });

        // Exports PDF/CSV : 10/minute par utilisateur
        RateLimiter::for('exports', function (Request $request) {
            return Limit::perMinute(10)->by(optional($request->user())->id ?: $request->ip());
        });

        // Import CSV dépenses : 5/minute par utilisateur
        RateLimiter::for('imports', function (Request $request) {
            return Limit::perMinute(5)->by(optional($request->user())->id ?: $request->ip());
        });

        // Endpoint cron : 60/minute par IP
        RateLimiter::for('cron', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip());
        });
    }
}
