@extends('layouts.auth')

@section('title', 'Verify your email')

@section('content')

    <h2 class="auth-title">Verify your email</h2>
    <p class="auth-subtitle">Enter the six-digit code we sent to <strong>{{ auth()->user()->email }}</strong>. The code expires in 10 minutes.</p>
    @if (session('status'))<div class="auth-notice" role="status">{{ session('status') }}</div>@endif
    @if ($errors->has('code'))<div class="auth-error-summary" role="alert">{{ $errors->first('code') }}</div>@endif
    <form class="auth-form" method="POST" action="{{ route('verification.verify') }}">
        @csrf
        <label for="code">Verification code</label>
        <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" minlength="6" aria-describedby="code-hint" required autofocus>
        <small id="code-hint" class="privacy-hint">Enter all six digits from the email.</small>
        <button class="auth-submit" type="submit">Verify email</button>
    </form>
    <form class="auth-signout" method="POST" action="{{ route('verification.send') }}">@csrf<button type="submit">Send a new code</button></form>
    <form class="auth-signout" method="POST" action="{{ route('logout') }}" data-pwa-clear-offline>@csrf<button type="submit">Sign out</button></form>
@endsection
