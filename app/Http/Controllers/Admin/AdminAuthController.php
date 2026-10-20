<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use App\Support\AccountActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PragmaRX\Google2FA\Google2FA;

final class AdminAuthController
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::guard('admin')->check()) {
            return redirect()->route('admin.dashboard');
        }

        if (request()->session()->has('admin_mfa_pending_user_id')) {
            return redirect()->route($this->pendingRoute(request()));
        }

        return view('admin.auth.login');
    }

    public function login(Request $request, AccountActivity $activity): RedirectResponse
    {
        if (Auth::guard('admin')->check()) {
            return redirect()->route('admin.dashboard');
        }

        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $credentials = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255'],
            'password' => ['required', 'string'],
        ]);
        $guard = Auth::guard('admin');
        if (! $guard->attempt($credentials + ['status' => 'active'], false)) {
            return back()->withErrors(['email' => 'These administrator credentials do not match our records.'])->onlyInput('email');
        }

        $user = $guard->user();
        if (! $user->hasAdminAccess() || ! $user->hasVerifiedEmail()) {
            $guard->logout();
            $request->session()->regenerate();

            return back()->withErrors(['email' => 'This account does not have verified administrator access.'])->onlyInput('email');
        }

        $request->session()->regenerate();
        $request->session()->put([
            'admin_mfa_pending_user_id' => $user->id,
            'admin_mfa_pending_at' => now()->timestamp,
        ]);
        $guard->logout();

        return redirect()->route($this->pendingRoute($request));
    }

    public function showMfaSetup(Request $request, Google2FA $google2fa): View|RedirectResponse
    {
        $user = $this->pendingAdmin($request);
        if (! $user) {
            return redirect()->route('admin.login');
        }

        if ($user->hasAdminMfaEnabled()) {
            return redirect()->route('admin.mfa.challenge');
        }

        if (! $user->two_factor_secret) {
            $user->forceFill(['two_factor_secret' => $google2fa->generateSecretKey()])->save();
        }

        return view('admin.auth.mfa-setup', [
            'email' => $user->email,
            'secret' => $user->two_factor_secret,
        ]);
    }

    public function enableMfa(Request $request, Google2FA $google2fa, AccountActivity $activity): RedirectResponse
    {
        $user = $this->pendingAdmin($request);
        if (! $user) {
            return redirect()->route('admin.login');
        }

        $validated = $request->validate(['code' => ['required', 'digits:6']]);
        $recoveryCodes = $this->newRecoveryCodes();
        $user = DB::transaction(function () use ($user, $google2fa, $validated, $recoveryCodes): User {
            $user = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $counter = $user->two_factor_secret
                ? $google2fa->verifyKeyNewer($user->two_factor_secret, $validated['code'], (int) ($user->two_factor_last_used_counter ?? 0), 1)
                : false;
            if (! $counter) {
                throw ValidationException::withMessages(['code' => 'That code did not match. Check your device and try again.']);
            }

            $user->forceFill([
                'two_factor_enabled_at' => now(),
                'two_factor_recovery_codes' => array_map(Hash::make(...), $recoveryCodes),
                'two_factor_last_used_counter' => $counter,
            ])->save();

            return $user;
        });
        $activity->audit($request, 'admin.mfa.enabled', $user, User::class, $user->id);

        $this->completePendingLogin($request, $user, $activity);
        $request->session()->put('admin_mfa_recovery_codes_display', $recoveryCodes);

        return redirect()->route('admin.mfa.recovery-codes');
    }

    public function showMfaChallenge(Request $request): View|RedirectResponse
    {
        $user = $this->pendingAdmin($request);
        if (! $user) {
            return redirect()->route('admin.login');
        }

        return $user->hasAdminMfaEnabled()
            ? view('admin.auth.mfa-challenge')
            : redirect()->route('admin.mfa.setup');
    }

    public function verifyMfaChallenge(Request $request, Google2FA $google2fa, AccountActivity $activity): RedirectResponse
    {
        $user = $this->pendingAdmin($request);
        if (! $user || ! $user->hasAdminMfaEnabled()) {
            return redirect()->route('admin.login');
        }

        $validated = $request->validate(['code' => ['required', 'string', 'min:6', 'max:32']]);
        $code = trim($validated['code']);
        if (preg_match('/^\d{6}$/', $code) === 1) {
            $freshUser = DB::transaction(function () use ($user, $google2fa, $code): ?User {
                $user = User::query()->whereKey($user->id)->lockForUpdate()->first();
                if (! $user?->hasAdminMfaEnabled()) {
                    return null;
                }

                $counter = $google2fa->verifyKeyNewer(
                    $user->two_factor_secret,
                    $code,
                    (int) ($user->two_factor_last_used_counter ?? 0),
                    1,
                );
                if (! $counter) {
                    return null;
                }

                $user->forceFill(['two_factor_last_used_counter' => $counter])->save();

                return $user;
            });

            if ($freshUser) {
                $this->completePendingLogin($request, $freshUser, $activity);

                return redirect()->route('admin.dashboard');
            }
        }

        $normalizedCode = strtoupper(str_replace('-', '', $code));
        $recoveryCodeUsed = DB::transaction(function () use ($user, $normalizedCode): bool {
            $user = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            foreach ($user->two_factor_recovery_codes ?? [] as $hash) {
                if (Hash::check($normalizedCode, $hash)) {
                    $user->forceFill([
                        'two_factor_secret' => null,
                        'two_factor_enabled_at' => null,
                        'two_factor_recovery_codes' => null,
                        'two_factor_last_used_counter' => null,
                    ])->save();

                    return true;
                }
            }

            return false;
        });

        if ($recoveryCodeUsed) {
            $activity->audit($request, 'admin.mfa.recovery_used', $user, User::class, $user->id);
            $request->session()->put('admin_mfa_reenrollment', true);

            return redirect()->route('admin.mfa.setup')->with('status', 'A recovery code was used. Set up your authenticator again to continue.');
        }

        $activity->security($request, 'admin.mfa.failed', $user);

        return back()->withErrors(['code' => 'That code was not accepted. Try again or use an unused recovery code.']);
    }

    public function showRecoveryCodes(Request $request): View|RedirectResponse
    {
        $codes = $request->session()->pull('admin_mfa_recovery_codes_display');
        if (! is_array($codes)) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.auth.mfa-recovery-codes', compact('codes'));
    }

    public function cancelMfa(Request $request): RedirectResponse
    {
        Auth::guard('admin')->logout();
        $request->session()->forget(['admin_mfa_pending_user_id', 'admin_mfa_pending_at', 'admin_mfa_reenrollment']);
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    public function logout(Request $request, AccountActivity $activity): RedirectResponse
    {
        $user = $request->user('admin');
        $activity->audit($request, 'admin.logout', $user, User::class, $user->id);
        Auth::guard('admin')->logout();
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    private function pendingAdmin(Request $request): ?User
    {
        $userId = $request->session()->get('admin_mfa_pending_user_id');
        $user = $userId ? User::query()->find($userId) : null;

        $pendingAt = (int) $request->session()->get('admin_mfa_pending_at', 0);
        if (! $user || $user->status !== 'active' || ! $user->hasAdminAccess() || ! $user->hasVerifiedEmail() || $pendingAt < now()->subMinutes(5)->timestamp) {
            $request->session()->forget(['admin_mfa_pending_user_id', 'admin_mfa_pending_at', 'admin_mfa_reenrollment']);

            return null;
        }

        return $user;
    }

    private function pendingRoute(Request $request): string
    {
        $user = $this->pendingAdmin($request);

        return $user?->hasAdminMfaEnabled() ? 'admin.mfa.challenge' : 'admin.mfa.setup';
    }

    private function completePendingLogin(Request $request, User $user, AccountActivity $activity): void
    {
        $request->session()->forget(['admin_mfa_pending_user_id', 'admin_mfa_pending_at', 'admin_mfa_reenrollment']);
        Auth::guard('admin')->login($user, false);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        $activity->audit($request, 'admin.login.succeeded', $user, User::class, $user->id);
    }

    /** @return list<string> */
    private function newRecoveryCodes(): array
    {
        return array_map(
            fn (): string => strtoupper(implode('-', str_split(bin2hex(random_bytes(8)), 4))),
            range(1, 8),
        );
    }
}
