<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use App\Services\Admin\AdminMfaService;
use App\Support\AccountActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;

final class AdminMfaController
{
    private const PENDING_USER = 'admin_mfa.pending_user_id';

    private const PENDING_STAGE = 'admin_mfa.pending_stage';

    private const PENDING_SECRET = 'admin_mfa.pending_secret';

    private const PENDING_EXPIRES = 'admin_mfa.pending_expires_at';

    public function challenge(Request $request): View|RedirectResponse|Response
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            $this->clearChallenge($request);

            return redirect()->route('admin.login')->withErrors([
                'email' => 'Your sign-in challenge expired. Please sign in again.',
            ]);
        }

        $stage = $request->session()->get(self::PENDING_STAGE);
        if ($stage === 'enroll') {
            $secret = Crypt::decryptString((string) $request->session()->get(self::PENDING_SECRET));

            return response()
                ->view('admin.auth.mfa-enrollment', [
                    'user' => $user,
                    'secret' => $secret,
                    'provisioningUri' => app(AdminMfaService::class)->provisioningUri($user, $secret),
                ])
                ->header('Cache-Control', 'no-store, private');
        }

        if ($stage === 'verify') {
            return response()
                ->view('admin.auth.mfa-challenge')
                ->header('Cache-Control', 'no-store, private');
        }

        $this->clearChallenge($request);

        return redirect()->route('admin.login')->withErrors([
            'email' => 'Your sign-in challenge is invalid. Please sign in again.',
        ]);
    }

    public function completeChallenge(
        Request $request,
        AdminMfaService $mfa,
        AccountActivity $activity,
    ): RedirectResponse {
        $validated = $request->validate([
            'code' => ['required', 'string', 'min:6', 'max:32'],
        ]);
        $user = $this->pendingUser($request);
        $stage = $request->session()->get(self::PENDING_STAGE);

        if (! $user) {
            $this->clearChallenge($request);

            return redirect()->route('admin.login')->withErrors([
                'code' => 'Your sign-in challenge expired. Please sign in again.',
            ]);
        }

        if ($stage === 'enroll') {
            $secret = Crypt::decryptString((string) $request->session()->get(self::PENDING_SECRET));
            $enrollment = $mfa->confirmEnrollment($user, $secret, $validated['code']);

            if ($enrollment === []) {
                $activity->security($request, 'admin.mfa.enrollment_failed', $user);

                return back()->withErrors(['code' => 'That verification code is invalid or has already been used.']);
            }

            $this->completeLogin($request, $user, $activity);
            $activity->audit($request, 'admin.mfa.enabled', $user, User::class, $user->id);
            $request->session()->put('admin_mfa.recovery_codes_once', $enrollment['codes']);

            return redirect()->route('admin.security.recovery-codes');
        }

        $factor = $stage === 'verify'
            ? $mfa->verifyAndConsumeCode($user, $validated['code'])
            : false;
        if ($factor === false) {
            $activity->security($request, 'admin.mfa.failed', $user);

            return back()->withErrors(['code' => 'That authenticator or recovery code is invalid.']);
        }

        if ($factor === 'recovery') {
            $activity->audit($request, 'admin.mfa.recovery_code.used', $user, User::class, $user->id);
            $request->session()->put(self::PENDING_STAGE, 'enroll');
            $request->session()->put(
                self::PENDING_SECRET,
                Crypt::encryptString($mfa->generateSecret()),
            );
            $request->session()->put(self::PENDING_EXPIRES, now()->addMinutes(5)->timestamp);

            return redirect()->route('admin.mfa.challenge')->with('status', 'Recovery code accepted. Set up a new authenticator to continue.');
        }

        $this->completeLogin($request, $user, $activity);

        return redirect()->intended(route('admin.dashboard'));
    }

    public function security(Request $request): View
    {
        $user = $request->user('admin');

        return view('admin.security.index', [
            'remainingRecoveryCodes' => count($user->two_factor_recovery_codes ?? []),
        ]);
    }

    public function stepUp(): View|Response
    {
        return response()
            ->view('admin.auth.mfa-step-up')
            ->header('Cache-Control', 'no-store, private');
    }

    public function verifyStepUp(
        Request $request,
        AdminMfaService $mfa,
        AccountActivity $activity,
    ): RedirectResponse {
        $validated = $request->validate([
            'code' => ['required', 'digits:6'],
        ]);
        $user = $request->user('admin');

        if ($mfa->verifyAndConsumeCode($user, $validated['code']) !== 'totp') {
            $activity->security($request, 'admin.mfa.step_up.failed', $user);

            return back()->withErrors(['code' => 'The authenticator code is invalid or has already been used.']);
        }

        $request->session()->put('admin_mfa.verified_at', now()->timestamp);
        $activity->audit($request, 'admin.mfa.step_up.succeeded', $user, User::class, $user->id);

        $returnTo = $request->session()->pull('admin_mfa.step_up_return');
        if (! is_string($returnTo) || ! str_starts_with($returnTo, '/admin/')) {
            $returnTo = route('admin.dashboard');
        }

        return redirect()->to($returnTo);
    }

    public function regenerateRecoveryCodes(
        Request $request,
        AdminMfaService $mfa,
        AccountActivity $activity,
    ): RedirectResponse {
        $validated = $request->validate([
            'code' => ['required', 'digits:6'],
        ]);
        $user = $request->user('admin');
        if ($mfa->verifyAndConsumeCode($user, $validated['code']) !== 'totp') {
            $activity->security($request, 'admin.mfa.recovery_codes.failed', $user);

            return back()->withErrors(['code' => 'The authenticator code is invalid or has already been used.']);
        }

        $codes = $mfa->regenerateRecoveryCodes($user);
        $activity->audit($request, 'admin.mfa.recovery_codes.regenerated', $user, User::class, $user->id);
        $request->session()->put('admin_mfa.recovery_codes_once', $codes);

        return redirect()->route('admin.security.recovery-codes');
    }

    public function showRecoveryCodes(Request $request): View|RedirectResponse|Response
    {
        $codes = $request->session()->get('admin_mfa.recovery_codes_once');
        if (! is_array($codes) || $codes === []) {
            return redirect()->route('admin.security');
        }

        return response()
            ->view('admin.security.recovery-codes', ['codes' => $codes])
            ->header('Cache-Control', 'no-store, private');
    }

    public function acknowledgeRecoveryCodes(Request $request): RedirectResponse
    {
        $request->session()->forget('admin_mfa.recovery_codes_once');

        return redirect()->intended(route('admin.dashboard'));
    }

    private function pendingUser(Request $request): ?User
    {
        if (! $request->hasSession()) {
            return null;
        }

        $expiresAt = $request->session()->get(self::PENDING_EXPIRES);
        if (! is_int($expiresAt) || $expiresAt < now()->timestamp) {
            return null;
        }

        $user = User::query()->find($request->session()->get(self::PENDING_USER));

        return $user
            && $user->status === 'active'
            && $user->hasVerifiedEmail()
            && $user->hasAdminAccess()
                ? $user
                : null;
    }

    private function completeLogin(Request $request, User $user, AccountActivity $activity): void
    {
        $this->clearChallenge($request);
        $request->session()->regenerate();

        Auth::guard('admin')->login($user, false);
        $request->session()->put('admin_session_version', (int) $user->admin_session_version);
        $request->session()->put('admin_mfa.verified_at', now()->timestamp);
        $user->forceFill(['last_login_at' => now()])->save();
        $activity->audit($request, 'admin.login.succeeded', $user, User::class, $user->id);
    }

    private function clearChallenge(Request $request): void
    {
        $request->session()->forget([
            self::PENDING_USER,
            self::PENDING_STAGE,
            self::PENDING_SECRET,
            self::PENDING_EXPIRES,
        ]);
    }
}
