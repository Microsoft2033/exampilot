@extends('layouts.auth')

@section('title', 'Set up administrator MFA')

@section('content')
    <h2 class="auth-title">Protect your administrator account</h2>
    <p class="auth-subtitle">Add this account to an authenticator app using the setup key below, then enter its six digit code.</p>

    @if (session('status'))
        <p class="status-message" role="status">{{ session('status') }}</p>
    @endif

    <div class="panel" aria-label="Authenticator setup key">
        <p><strong>Account</strong><br>{{ $email }}</p>
        <p><strong>Setup key</strong><br><code>{{ $secret }}</code></p>
        <p class="privacy-hint">Keep this key private. It can generate administrator sign-in codes.</p>
    </div>

    <form class="auth-form" method="POST" action="{{ route('admin.mfa.enable') }}">
        @csrf
        <label for="code">Authenticator code</label>
        <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" minlength="6" required autofocus>
        @error('code')<p class="field-error" role="alert">{{ $message }}</p>@enderror
        <button class="auth-submit" type="submit">Verify and secure account</button>
    </form>
    <form method="POST" action="{{ route('admin.mfa.cancel') }}">@csrf<button class="auth-back" type="submit">Cancel and sign out</button></form>
@endsection
