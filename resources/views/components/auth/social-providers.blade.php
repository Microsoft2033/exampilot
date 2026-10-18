<div class="social-auth" aria-label="Sign in with a social account">
    @if ($errors->has('social'))
        <div class="auth-error-summary" role="alert">{{ $errors->first('social') }}</div>
    @endif
    <div class="social-auth-buttons">
        <a class="social-auth-button" href="{{ route('oauth.redirect', ['provider' => 'google']) }}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92a5.06 5.06 0 0 1-2.2 3.32v2.77h3.57c2.08-1.92 3.27-4.74 3.27-8.1Z"/><path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.65l-3.57-2.77c-.99.66-2.25 1.06-3.71 1.06-2.86 0-5.28-1.93-6.15-4.53H2.16v2.86A11 11 0 0 0 12 23Z"/><path fill="#FBBC05" d="M5.85 14.11a6.6 6.6 0 0 1 0-4.22V7.03H2.16a11 11 0 0 0 0 9.94l3.69-2.86Z"/><path fill="#EA4335" d="M12 4.36c1.62 0 3.07.56 4.21 1.64l3.15-3.15C17.45 1.09 14.97 0 12 0a11 11 0 0 0-9.84 7.03l3.69 2.86C6.72 7.29 9.14 4.36 12 4.36Z"/></svg>
            <span>Continue with Google</span>
        </a>
        <a class="social-auth-button" href="{{ route('oauth.redirect', ['provider' => 'apple']) }}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M16.37 12.46c.02 2.2 1.93 2.93 1.95 2.94-.02.05-.3 1.03-1 2.04-.6.87-1.23 1.73-2.22 1.75-.97.02-1.28-.57-2.38-.57s-1.45.55-2.37.59c-.95.04-1.67-.94-2.28-1.8-1.24-1.8-2.19-5.09-.92-7.3a3.53 3.53 0 0 1 2.97-1.8c.93-.02 1.8.63 2.38.63.57 0 1.64-.78 2.76-.67.47.02 1.8.19 2.65 1.43-.07.05-1.58.92-1.56 2.76ZM14.55 5.36a3.44 3.44 0 0 1 2.24-1.15 3.5 3.5 0 0 1-.82 2.48 2.94 2.94 0 0 1-2.23 1.06 3.38 3.38 0 0 1 .81-2.39Z"/></svg>
            <span>Continue with Apple</span>
        </a>
    </div>
    <div class="social-auth-divider"><span>or continue with email</span></div>
</div>
