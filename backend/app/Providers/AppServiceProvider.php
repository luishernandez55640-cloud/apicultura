<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $key = strtolower(trim((string) ($request->input('usuario') ?? $request->input('identificador') ?? 'guest')));

            return [
                Limit::perMinute(5)->by($key.'|'.$request->ip())->response(function () {
                    return response()->json([
                        'message' => 'Demasiados intentos. Intente nuevamente en 1 minuto.',
                        'retry_after_seconds' => 60,
                    ], 429);
                }),
                // Protección anti password-spraying global por IP
                Limit::perMinute(20)->by('ip:'.$request->ip())->response(function () {
                    return response()->json([
                        'message' => 'Demasiados intentos desde esta red. Intente nuevamente en 1 minuto.',
                        'retry_after_seconds' => 60,
                    ], 429);
                }),
            ];
        });

        RateLimiter::for('account-lookup', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip())->response(function () {
                return response()->json([
                    'message' => 'Demasiadas consultas de recuperación desde esta IP. Intente nuevamente en 1 minuto.',
                ], 429);
            });
        });

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('arco-public', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('reports', function (Request $request) {
            return Limit::perMinute(20)->by($request->user()?->id ?: $request->ip());
        });
    }
}
