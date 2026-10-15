@extends('layouts.auth')

@section('title', 'Reset password')

@section('content')
    <span class="eyebrow">Account recovery</span>
    <h2 class="auth-title">Forgot your password?</h2>
    <p class="auth-subtitle">Enter the email on your account. If it matches, we’ll send you a reset link.</p>
    @if (session('status'))<div class="auth-notice" role="status">{{ session('status') }}</div>@endif
    <form class="auth-form" method="POST" action="{{ route('password.email') }}">
        @csrf
        <label for="email">Email address</label>
        <input id="email" name="email" type="email" autocomplete="email" value="{{ old('email') }}" required autofocus>
        @error('email')<span class="field-error">{{ $message }}</span>@enderror
        <button class="auth-submit" type="submit">Send reset link <span aria-hidden="true">→</span></button>
    </form>
    <p class="auth-switch"><a href="{{ route('login') }}">← Back to sign in</a></p>
@endsection
