<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use App\Support\AccountActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
        if (Auth::guard('admin')->check()) {
            return redirect()->route('admin.dashboard');
        }

        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $credentials = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255'],
            'password' => ['required', 'string'],
        ]);
        $guard = Auth::guard('admin');
        if (! $guard->attempt($credentials + ['status' => 'active'], $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'These administrator credentials do not match our records.'])->onlyInput('email');
        }

        $user = $guard->user();
        if (! $user->hasAdminAccess() || ! $user->hasVerifiedEmail()) {
            $guard->logout();
            $request->session()->regenerate();

            return back()->withErrors(['email' => 'This account does not have verified administrator access.'])->onlyInput('email');
        }

        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        $activity->audit($request, 'admin.login.succeeded', $user, User::class, $user->id);

        return redirect()->route('admin.dashboard');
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
}
