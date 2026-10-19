<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\UserProfile;
use App\Support\AccountActivity;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Throwable;

class SocialAuthController
{
    public function redirect(Request $request, string $provider): RedirectResponse
    {
        if (! $this->isConfigured($provider)) {
            return back()->withErrors(['social' => ucfirst($provider).' sign-in is not configured yet.']);
        }

        try {
            if ($provider === 'apple') {
                return Socialite::driver('apple')->stateless()->cookieNonce()->scopes(['name', 'email'])->redirect();
            }

            return Socialite::driver('google')
                ->scopes(['openid', 'email', 'profile'])
                ->with(['prompt' => 'select_account'])
                ->redirect();
        } catch (Throwable $exception) {
            $this->logFailure($provider, $exception);

            return back()->withErrors(['social' => 'We could not start '.ucfirst($provider).' sign-in. Please try again.']);
        }
    }

    public function googleCallback(Request $request, AccountActivity $activity): RedirectResponse
    {
        return $this->complete($request, 'google', $activity);
    }

    public function appleCallback(Request $request, AccountActivity $activity): RedirectResponse
    {
        return $this->complete($request, 'apple', $activity);
    }

    private function complete(Request $request, string $provider, AccountActivity $activity): RedirectResponse
    {
        if (! $this->isConfigured($provider)) {
            return redirect()->route('login')->withErrors(['social' => ucfirst($provider).' sign-in is not configured yet.']);
        }

        try {
            $driver = Socialite::driver($provider);
            if ($provider === 'apple') {
                $driver->stateless()->cookieNonce();
            }
            $identity = $driver->user();
        } catch (InvalidStateException $exception) {
            $this->logFailure($provider, $exception);

            return redirect()->route('login')->withErrors(['social' => 'Your sign-in session expired. Please start again.']);
        } catch (Throwable $exception) {
            $this->logFailure($provider, $exception);

            return redirect()->route('login')->withErrors(['social' => 'We could not verify your '.ucfirst($provider).' account. Please try again.']);
        }

        $providerId = trim((string) $identity->getId());
        $providerEmail = $this->normalizeEmail($identity->getEmail());
        $verifiedEmail = $this->hasVerifiedEmail($identity, $provider);

        if ($providerId === '') {
            return redirect()->route('login')->withErrors(['social' => 'The provider did not return an account identifier.']);
        }

        try {
            $user = DB::transaction(function () use ($provider, $providerId, $providerEmail, $verifiedEmail, $identity, $request, $activity): User {
                $socialAccount = SocialAccount::query()
                    ->where('provider', $provider)
                    ->where('provider_user_id', $providerId)
                    ->first();

                if ($socialAccount) {
                    if ($providerEmail && $socialAccount->provider_email !== $providerEmail) {
                        $socialAccount->forceFill(['provider_email' => $providerEmail])->save();
                    }

                    $user = $socialAccount->user;
                    if ($user->status !== 'active') {
                        throw new \DomainException('This account is not active. Contact support for help.');
                    }
                    if ($user->hasAdminAccess()) {
                        throw new \DomainException('Use the administrator sign-in page for this account.');
                    }

                    $this->recordLogin($request, $activity, $user, $provider);

                    return $user;
                }

                if (! $providerEmail || ! $verifiedEmail) {
                    throw new \DomainException('A verified email address is required to create or link your account.');
                }

                $user = User::query()->where('email', $providerEmail)->first();
                $created = false;

                if ($user) {
                    if ($user->status !== 'active') {
                        throw new \DomainException('This account is not active. Contact support for help.');
                    }
                    if ($user->hasAdminAccess()) {
                        throw new \DomainException('Use the administrator sign-in page for this account.');
                    }
                    if (! $user->hasVerifiedEmail()) {
                        $user->forceFill(['email_verified_at' => now()])->save();
                    }
                } else {
                    $name = trim((string) $identity->getName());
                    if ($name === '') {
                        $name = Str::of((string) Str::before($providerEmail, '@'))->replace(['.', '_', '-'], ' ')->title()->limit(120, '')->toString();
                    }
                    $user = User::query()->create([
                        'name' => Str::limit($name ?: 'ExamPilot learner', 120, ''),
                        'email' => $providerEmail,
                        'password' => Str::random(64),
                        'email_verified_at' => now(),
                        'status' => 'active',
                    ]);

                    $studentRole = Role::query()->firstOrCreate(
                        ['name' => 'student'],
                        ['label' => 'Student', 'is_system' => true],
                    );
                    $user->roles()->syncWithoutDetaching([$studentRole->id]);
                    UserProfile::query()->firstOrCreate(['user_id' => $user->id], ['timezone' => 'Africa/Lagos']);
                    $activity->audit($request, 'user.registered', $user, User::class, $user->id, ['provider' => $provider]);
                    $activity->audit($request, 'role.assigned', $user, User::class, $user->id, ['role' => 'student']);
                }

                SocialAccount::query()->create([
                    'user_id' => $user->id,
                    'provider' => $provider,
                    'provider_user_id' => $providerId,
                    'provider_email' => $providerEmail,
                ]);

                $this->recordLogin($request, $activity, $user, $provider);

                return $user;
            });
        } catch (\DomainException $exception) {
            $route = str_contains($exception->getMessage(), 'administrator sign-in') ? 'admin.login' : 'login';

            return redirect()->route($route)->withErrors(['social' => $exception->getMessage()]);
        } catch (QueryException $exception) {
            $this->logFailure($provider, $exception);

            return redirect()->route('login')->withErrors(['social' => 'We could not finish linking your account. Please try again.']);
        } catch (Throwable $exception) {
            $this->logFailure($provider, $exception);

            return redirect()->route('login')->withErrors(['social' => 'We could not finish signing you in. Please try again.']);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    private function hasVerifiedEmail(\Laravel\Socialite\Contracts\User $identity, string $provider): bool
    {
        $raw = $identity->getRaw();
        $claim = $provider === 'google'
            ? ($raw['email_verified'] ?? $raw['verified_email'] ?? false)
            : ($raw['email_verified'] ?? false);

        return filter_var($claim, FILTER_VALIDATE_BOOLEAN);
    }

    private function normalizeEmail(?string $email): ?string
    {
        $email = is_string($email) ? Str::lower(trim($email)) : '';

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    private function isConfigured(string $provider): bool
    {
        return filled(config("services.{$provider}.client_id"))
            && filled(config("services.{$provider}.client_secret"))
            && filled(config("services.{$provider}.redirect"));
    }

    private function recordLogin(Request $request, AccountActivity $activity, User $user, string $provider): void
    {
        $user->forceFill(['last_login_at' => now()])->save();
        $activity->audit($request, 'login.succeeded', $user, User::class, $user->id, ['provider' => $provider]);
    }

    private function logFailure(string $provider, Throwable $exception): void
    {
        Log::warning('Social sign-in failed.', [
            'provider' => $provider,
            'exception' => $exception::class,
        ]);
    }
}
