<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use App\Services\Admin\AdminMfaService;
use App\Support\AccountActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

final class AdminAuthController
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::guard('admin')->check()) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.auth.login');
    }

    public function login(Request $request, AccountActivity $activity): RedirectResponse
    {
        $guard = Auth::guard('admin');
        if ($guard->check()) {
            return redirect()->route('admin.dashboard');
        }

        $request->session()->forget('admin_mfa.recovery_codes_once');
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $credentials = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()->where('email', $credentials['email'])->first();
        if (! $user || $user->status !== 'active' || ! Hash::check($credentials['password'], $user->password)) {
            $activity->security($request, 'admin.login.failed');

            return back()->withErrors(['email' => 'These administrator credentials do not match our records.'])->onlyInput('email');
        }

        if (! $user->hasAdminAccess() || ! $user->hasVerifiedEmail()) {
            $activity->security($request, 'admin.login.denied', $user);

            return back()->withErrors(['email' => 'This account does not have verified administrator access.'])->onlyInput('email');
        }

        $request->session()->regenerate();
        $request->session()->put('admin_mfa.pending_user_id', $user->id);
        $request->session()->put('admin_mfa.pending_expires_at', now()->addMinutes(5)->timestamp);

        if ($user->two_factor_enabled_at && $user->two_factor_secret) {
            $request->session()->put('admin_mfa.pending_stage', 'verify');

            return redirect()->route('admin.mfa.challenge');
        }

        $request->session()->put('admin_mfa.pending_stage', 'enroll');
        $request->session()->put(
            'admin_mfa.pending_secret',
            Crypt::encryptString(app(AdminMfaService::class)->generateSecret()),
        );

        return redirect()->route('admin.mfa.challenge');
    }

    public function logout(Request $request, AccountActivity $activity): RedirectResponse
    {
        $user = $request->user('admin');
        $activity->audit($request, 'admin.logout', $user, User::class, $user->id);
        Auth::guard('admin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
