@extends('layouts.auth')

@section('title', 'Administrator verification')

@section('content')
    <h2 class="auth-title">Verify it’s you</h2>
    <p class="auth-subtitle">Enter the current code from your authenticator app or one unused recovery code.</p>

    <form class="auth-form" method="POST" action="{{ route('admin.mfa.verify') }}">
        @csrf
        <label for="code">Authenticator or recovery code</label>
        <input id="code" name="code" type="text" autocomplete="one-time-code" autocapitalize="characters" maxlength="32" required autofocus>
        @error('code')<p class="field-error" role="alert">{{ $message }}</p>@enderror
        <button class="auth-submit" type="submit">Verify and sign in</button>
    </form>
    <form method="POST" action="{{ route('admin.mfa.cancel') }}">@csrf<button class="auth-back" type="submit">Cancel and sign out</button></form>
@endsection
