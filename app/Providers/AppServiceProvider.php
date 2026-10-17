<?php

namespace App\Providers;

use App\Contracts\PastQuestionProvider;
use App\Providers\PastQuestions\AlocAdapter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PastQuestionProvider::class, AlocAdapter::class);
    }

    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request): array {
            $email = $request->input('email');
            $emailKey = is_string($email) ? Str::lower(trim($email)) : '';

            return [
                Limit::perMinute(5)->by($emailKey.'|'.$request->ip()),
                Limit::perMinute(20)->by((string) $request->ip()),
            ];
        });

        RateLimiter::for('registration', fn (Request $request) => Limit::perMinute(3)->by((string) $request->ip()));
        RateLimiter::for('password-reset', function (Request $request): array {
            $email = $request->input('email');
            $emailKey = is_string($email) ? Str::lower(trim($email)) : '';

            return [
                Limit::perMinute(3)->by($emailKey.'|'.$request->ip()),
                Limit::perMinute(10)->by((string) $request->ip()),
            ];
        });
    }
}
