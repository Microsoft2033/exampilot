<?php

namespace App\Providers;

use App\Contracts\PastQuestionProvider;
use App\Models\User;
use App\Services\Questions\PastQuestionProviderRegistry;
use App\Services\Questions\PastQuestionSearchCache;
use App\Services\Ai\AiTutorProviderRegistry;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PastQuestionProviderRegistry::class, fn ($app): PastQuestionProviderRegistry =>
            new PastQuestionProviderRegistry($app, config('past_questions.providers', []), $app->make(PastQuestionSearchCache::class)));
        $this->app->singleton(AiTutorProviderRegistry::class, fn ($app): AiTutorProviderRegistry =>
            new AiTutorProviderRegistry($app, config('ai.providers', [])));
        $this->app->bind(PastQuestionProvider::class, fn ($app): PastQuestionProvider =>
            $app->make(PastQuestionProviderRegistry::class)->default());
    }

    public function boot(): void
    {
        Paginator::defaultView('vendor.pagination.exampilot');
        Paginator::defaultSimpleView('vendor.pagination.exampilot');

        Event::listen(function (\SocialiteProviders\Manager\SocialiteWasCalled $event): void {
            $event->extendSocialite('apple', \SocialiteProviders\Apple\Provider::class);
        });

        foreach (['content.sources.manage', 'content.questions.manage', 'content.sources.review', 'content.questions.review', 'billing.catalog.manage', 'ai.usage.view', 'ai.credits.adjust', 'mock.blueprints.manage', 'audit.logs.view', 'platform.alerts.view', 'staff.access', 'staff.manage'] as $ability) {
            Gate::define($ability, fn (User $user): bool => $user->hasPermission($ability));
        }
        Gate::define('content.sources.access', fn (User $user): bool =>
            $user->hasPermission('content.sources.manage') || $user->hasPermission('content.sources.review'));
        Gate::define('content.questions.access', fn (User $user): bool =>
            $user->hasPermission('content.questions.manage') || $user->hasPermission('content.questions.review'));
        Gate::define('admin.access', fn (User $user): bool => $user->hasAdminAccess());
        Gate::define('student.access', fn (User $user): bool => $user->hasRole('student') && ! $user->hasAdminAccess());

        RateLimiter::for('login', function (Request $request): array {
            $email = $request->input('email');
            $emailKey = is_string($email) ? Str::lower(trim($email)) : '';

            return [
                Limit::perMinute(5)->by($emailKey.'|'.$request->ip()),
                Limit::perMinute(20)->by((string) $request->ip()),
            ];
        });
        RateLimiter::for('admin-mfa', fn (Request $request) => Limit::perMinutes(15, 5)
            ->by((string) $request->session()->get('admin_mfa.pending_user_id', 'unknown').'|'.$request->ip()));

        RateLimiter::for('registration', fn (Request $request) => Limit::perMinute(3)->by((string) $request->ip()));
        RateLimiter::for('password-reset', function (Request $request): array {
            $email = $request->input('email');
            $emailKey = is_string($email) ? Str::lower(trim($email)) : '';

            return [
                Limit::perMinute(3)->by($emailKey.'|'.$request->ip()),
                Limit::perMinute(10)->by((string) $request->ip()),
            ];
        });
        RateLimiter::for('practice-start', fn (Request $request) => Limit::perMinute(6)->by((string) ($request->user()?->id ?? $request->ip())));
        RateLimiter::for('practice-submit', fn (Request $request) => Limit::perMinute(12)->by((string) ($request->user()?->id ?? $request->ip())));
        RateLimiter::for('ai-tutor', fn (Request $request) => Limit::perMinute(3)->by((string) ($request->user()?->id ?? $request->ip())));
        RateLimiter::for('quiz-actions', fn (Request $request) => Limit::perMinute(60)->by((string) ($request->user()?->id ?? $request->ip())));
        RateLimiter::for('conversation-delete', fn (Request $request) => Limit::perMinute(20)->by((string) ($request->user()?->id ?? $request->ip())));
        RateLimiter::for('question-report', fn (Request $request) => Limit::perMinute(5)->by((string) ($request->user()?->id ?? $request->ip())));
        RateLimiter::for('billing-checkout', fn (Request $request) => Limit::perMinute(5)->by((string) ($request->user()?->id ?? $request->ip())));
        RateLimiter::for('paystack-webhook', fn (Request $request) => Limit::perMinute(120)->by((string) $request->ip()));
    }
}
