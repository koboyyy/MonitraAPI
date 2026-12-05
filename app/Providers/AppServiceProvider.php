<?php

namespace App\Providers;

use App\Contracts\SkorKarakterProvider;
use App\Events\KehadiranSubuhDiubah;
use App\Jobs\HitungUlangStreak;
use App\Services\FcmPushProvider;
use App\Services\NoopPushProvider;
use App\Services\NullSkorKarakterProvider;
use App\Services\PushProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SkorKarakterProvider::class, NullSkorKarakterProvider::class);
        $this->app->bind(
            PushProvider::class,
            app()->environment('testing') ? NoopPushProvider::class : FcmPushProvider::class,
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $allowedOrigins = config('cors.allowed_origins', []);
        if (app()->isProduction() && in_array('*', $allowedOrigins, true)) {
            throw new RuntimeException('CORS_ORIGINS tidak boleh menggunakan wildcard di production.');
        }

        if (! app()->routesAreCached()) {
            Route::get('/healthz', function () {
                try {
                    DB::connection()->getPdo();

                    return response()->json(['status' => 'up']);
                } catch (\Throwable) {
                    return response()->json(['status' => 'down'], 503);
                }
            });
        }

        Event::listen(
            KehadiranSubuhDiubah::class,
            fn (KehadiranSubuhDiubah $event) => HitungUlangStreak::dispatch($event->santriId)->afterCommit(),
        );

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('password', fn (Request $request) => Limit::perMinute(5)->by(
            (string) ($request->user()?->getAuthIdentifier() ?? $request->ip()),
        ));
        RateLimiter::for('export', fn (Request $request) => Limit::perMinute(10)->by(
            (string) ($request->user()?->getAuthIdentifier() ?? $request->ip()).'|'.$request->path(),
        ));
        RateLimiter::for('upload', fn (Request $request) => Limit::perMinute(20)->by(
            (string) ($request->user()?->getAuthIdentifier() ?? $request->ip()),
        ));
        RateLimiter::for(
            'api',
            fn (Request $request) => Limit::perMinute(120)->by(
                (string) ($request->user()?->getAuthIdentifier() ?? $request->ip()),
            ),
        );
    }
}
