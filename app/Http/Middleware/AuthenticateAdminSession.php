<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateAdminSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('admin');
        $user = $guard->user();

        if (! $request->hasSession() || ! $user || ! $user->getAuthPassword()) {
            return $next($request);
        }

        if ($guard->viaRemember()) {
            $request->session()->put([
                'admin_mfa_pending_user_id' => $user->id,
                'admin_mfa_pending_at' => now()->timestamp,
            ]);
            $guard->logoutCurrentDevice();
            $request->session()->regenerate();

            return redirect()->route($user->hasAdminMfaEnabled() ? 'admin.mfa.challenge' : 'admin.mfa.setup');
        }

        $sessionKey = 'password_hash_admin';
        $passwordHash = $guard->hashPasswordForCookie($user->getAuthPassword());

        if (! $request->session()->has($sessionKey)) {
            $request->session()->put($sessionKey, $passwordHash);
        } elseif (! hash_equals((string) $request->session()->get($sessionKey), $passwordHash)) {
            $guard->logoutCurrentDevice();
            $request->session()->flush();

            throw new AuthenticationException('Unauthenticated.', ['admin'], route('admin.login'));
        }

        return tap($next($request), function () use ($request, $guard, $sessionKey): void {
            $user = $guard->user();

            if ($user?->getAuthPassword()) {
                $request->session()->put($sessionKey, $guard->hashPasswordForCookie($user->getAuthPassword()));
            }
        });
    }
}
