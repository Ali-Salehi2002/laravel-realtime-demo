<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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
        RateLimiter::for('voice-signals', function (Request $request): array {
            $room = (string) $request->route('roomCode');
            $seat = (string) $request->input('seat_index', 'unknown');
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(600)->by("voice-seat:{$room}:{$seat}:{$ip}"),
                Limit::perMinute(2400)->by("voice-ip:{$ip}"),
            ];
        });
    }
}
