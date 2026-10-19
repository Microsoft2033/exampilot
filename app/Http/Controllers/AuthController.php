<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Models\UserProfile;
use App\Notifications\EmailVerificationOtp;
use App\Support\AccountActivity;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class AuthController
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function showRegistration(): View
    {
        return view('auth.register');
    }

    public function register(Request $request, AccountActivity $activity): RedirectResponse
    {
        $this->normalizeEmail($request);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', PasswordRule::min(6)],
        ], [
            'name.required' => 'Tell us your name to create your study space.',
            'name.max' => 'Your name must be 120 characters or fewer.',
            'email.required' => 'Enter your email address to continue.',
            'email.email' => 'That email address does not look right. Check it and try again.',
            'email.unique' => 'An account already uses that email. Sign in or reset your password instead.',
            'password.required' => 'Create a password for your account.',
            'password.confirmed' => 'Those passwords do not match. Enter them again.',
            'password.min' => 'Use at least 6 characters for your password.',
        ]);

        $user = DB::transaction(function () use ($validated, $request, $activity): User {
            $user = User::query()->create([
                'name' => trim($validated['name']),
                'email' => $validated['email'],
                'password' => $validated['password'],
                'status' => 'active',
            ]);

            $studentRole = Role::query()->firstOrCreate(
                ['name' => 'student'],
                ['label' => 'Student', 'is_system' => true],
            );
            $user->roles()->attach($studentRole->id);
            UserProfile::query()->create(['user_id' => $user->id, 'timezone' => 'Africa/Lagos']);
            $activity->audit($request, 'user.registered', $user, User::class, $user->id);
            $activity->audit($request, 'role.assigned', $user, User::class, $user->id, ['role' => 'student']);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();
        $codeSent = $this->sendVerificationCode($user);

        return redirect()->route('verification.notice')->with('status', $codeSent
            ? 'Your account is ready. Enter the verification code sent to your email.'
            : 'Your account is ready, but we could not send the code. Request a new code below.');
    }

    public function login(Request $request, AccountActivity $activity): RedirectResponse
    {
        $this->normalizeEmail($request);
        $credentials = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Enter the email you used to create your account.',
            'email.email' => 'That email address does not look right. Check it and try again.',
            'password.required' => 'Enter your password to sign in.',
        ]);

        if (! Auth::attempt($credentials + ['status' => 'active'], $request->boolean('remember'))) {
            $activity->security($request, 'login.failed', metadata: ['email_hash' => hash_hmac('sha256', $credentials['email'], (string) config('app.key'))]);

            return back()->withErrors(['email' => 'These credentials do not match our records.'])->onlyInput('email');
        }

        if ($request->user()->hasAdminAccess()) {
            Auth::guard('web')->logout();
            $request->session()->regenerate();

            return redirect()->route('admin.login')->with('status', 'Use the administrator sign-in page for this account.');
        }

        $request->session()->regenerate();
        $user = $request->user();
        $user->forceFill(['last_login_at' => now()])->save();
        $activity->audit($request, 'login.succeeded', $user, User::class, $user->id);

        return $user->hasVerifiedEmail()
            ? redirect()->intended(route('dashboard'))
            : redirect()->route('verification.notice');
    }

    public function logout(Request $request, AccountActivity $activity): RedirectResponse
    {
        $user = $request->user();
        $activity->audit($request, 'logout', $user, $user ? User::class : null, $user?->id);
        Auth::guard('web')->logout();
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    public function showForgotPassword(): View
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $this->normalizeEmail($request);
        $validated = $request->validate(['email' => ['required', 'email:rfc', 'max:255']], [
            'email.required' => 'Enter your account email and we’ll send reset instructions if it matches.',
            'email.email' => 'That email address does not look right. Check it and try again.',
        ]);
        Password::sendResetLink($validated);

        return back()->with('status', 'If an account matches that email, a password reset link will be sent.');
    }

    public function showResetPassword(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function resetPassword(Request $request, AccountActivity $activity): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'password' => ['required', 'confirmed', PasswordRule::min(6)],
        ], [
            'email.required' => 'Enter the email connected to your reset link.',
            'email.email' => 'That email address does not look right. Check it and try again.',
            'password.required' => 'Choose a new password to continue.',
            'password.confirmed' => 'Those passwords do not match. Enter them again.',
            'password.min' => 'Use at least 6 characters for your password.',
        ]);
        $validated['email'] = Str::lower(trim($validated['email']));

        $status = Password::reset($validated, function (User $user, string $password) use ($request, $activity): void {
            $user->forceFill(['password' => $password])->setRememberToken(Str::random(60))->save();
            $activity->audit($request, 'password.reset', $user, User::class, $user->id);
            event(new PasswordReset($user));
        });

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', 'Your password has been reset. You can now sign in.')
            : back()->withErrors(['email' => 'That reset link is invalid or has expired.'])->onlyInput('email');
    }

    public function verificationNotice(): View|RedirectResponse
    {
        return request()->user()->hasVerifiedEmail()
            ? redirect()->route('dashboard')
            : view('auth.verify-email');
    }

    public function verifyEmailCode(Request $request, AccountActivity $activity): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'digits:6'],
        ], [
            'code.required' => 'Enter the six-digit code from your email.',
            'code.digits' => 'The verification code must contain six digits.',
        ]);

        $user = $request->user();
        if ($user->hasVerifiedEmail()) {
            return redirect()->route('dashboard');
        }

        $result = DB::transaction(function () use ($user, $validated): string {
            $record = DB::table('email_verification_codes')
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (! $record || now()->greaterThan(\Illuminate\Support\Carbon::parse($record->expires_at))) {
                return 'expired';
            }
            if ((int) $record->attempts >= 5) {
                return 'locked';
            }

            DB::table('email_verification_codes')->where('id', $record->id)->increment('attempts');
            if (! Hash::check($validated['code'], $record->code_hash)) {
                return 'invalid';
            }

            $user->forceFill(['email_verified_at' => now()])->save();
            DB::table('email_verification_codes')->where('id', $record->id)->delete();

            return 'verified';
        });

        if ($result !== 'verified') {
            $message = match ($result) {
                'locked' => 'Too many incorrect attempts. Request a new code to continue.',
                'expired' => 'That code has expired. Request a new code to continue.',
                default => 'That code is not correct. Check your email and try again.',
            };
            $activity->security($request, 'email.verification_code.failed', $user);

            return back()->withErrors(['code' => $message]);
        }

        $activity->audit($request, 'email.verified', $user, User::class, $user->id, ['method' => 'otp']);

        return redirect()->intended(route('dashboard'))->with('status', 'Your email has been verified.');
    }

    public function resendVerification(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user->hasVerifiedEmail()) {
            return redirect()->route('dashboard');
        }

        $lastSentAt = DB::table('email_verification_codes')->where('user_id', $user->id)->value('last_sent_at');
        if ($lastSentAt && now()->lt(\Illuminate\Support\Carbon::parse($lastSentAt)->addMinute())) {
            return back()->withErrors(['code' => 'Wait a minute before requesting another code.']);
        }

        if (! $this->sendVerificationCode($user)) {
            return back()->withErrors(['code' => 'We could not send a new code right now. Please try again.']);
        }

        return back()->with('status', 'A new verification code has been sent to your email.');
    }

    public function updateProfile(Request $request, AccountActivity $activity): RedirectResponse
    {
        $validated = $request->validate(['name' => ['required', 'string', 'max:120']], [
            'name.required' => 'Your name can’t be empty.',
            'name.max' => 'Your name must be 120 characters or fewer.',
        ]);
        $user = $request->user();
        $user->forceFill(['name' => trim($validated['name'])])->save();
        $activity->audit($request, 'profile.updated', $user, User::class, $user->id);

        return back()->with('status', 'Your profile has been updated.');
    }

    public function profile(): View
    {
        return view('auth.profile');
    }

    private function normalizeEmail(Request $request): void
    {
        $email = $request->input('email');

        if (is_string($email)) {
            $request->merge(['email' => Str::lower(trim($email))]);
        }
    }

    private function sendVerificationCode(User $user): bool
    {
        $code = (string) random_int(100000, 999999);
        $now = now();

        DB::table('email_verification_codes')->updateOrInsert(
            ['user_id' => $user->id],
            [
                'code_hash' => Hash::make($code),
                'attempts' => 0,
                'expires_at' => $now->copy()->addMinutes(10),
                'last_sent_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );

        try {
            Notification::route('mail', $user->email)->notify(new EmailVerificationOtp($code));
        } catch (\Throwable $exception) {
            DB::table('email_verification_codes')->where('user_id', $user->id)->delete();
            Log::warning('Email verification code delivery failed.', [
                'user_id' => $user->id,
                'exception' => $exception::class,
            ]);

            return false;
        }

        return true;
    }
}
