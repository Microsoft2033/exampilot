@extends('layouts.auth')

@section('title', 'Choose a new password')

@section('content')
    <span class="eyebrow">Account recovery</span>
    <h2 class="auth-title">Choose a new password</h2>
    <p class="auth-subtitle">Use at least 12 characters for your new password.</p>
    @if ($errors->any())<div class="auth-error-summary" role="alert">The reset link may have expired. Check your details and try again.</div>@endif
    <form class="auth-form" method="POST" action="{{ route('password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <label for="email">Email address</label>
        <input id="email" name="email" type="email" autocomplete="email" value="{{ old('email', $email) }}" required>
        @error('email')<span class="field-error">{{ $message }}</span>@enderror
        <label for="password">New password</label>
        <input id="password" name="password" type="password" autocomplete="new-password" required>
        @error('password')<span class="field-error">{{ $message }}</span>@enderror
        <label for="password_confirmation">Confirm new password</label>
        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
        <button class="auth-submit" type="submit">Save new password <span aria-hidden="true">→</span></button>
    </form>
@endsection
