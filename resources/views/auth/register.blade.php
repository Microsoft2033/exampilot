@extends('layouts.auth')

@section('title', 'Create your account')

@section('content')
    <span class="eyebrow">Get started</span>
    <h2 class="auth-title">Create your account</h2>
    <p class="auth-subtitle">Set up your student learning space.</p>
    @if ($errors->any())<div class="auth-error-summary" role="alert">Please check the highlighted details and try again.</div>@endif
    <form class="auth-form" method="POST" action="{{ route('register.store') }}">
        @csrf
        <label for="name">Full name</label>
        <input id="name" name="name" type="text" autocomplete="name" value="{{ old('name') }}" required autofocus class="{{ $errors->has('name') ? 'is-invalid' : '' }}">
        @error('name')<span class="field-error">{{ $message }}</span>@enderror
        <label for="email">Email address</label>
        <input id="email" name="email" type="email" autocomplete="email" value="{{ old('email') }}" required class="{{ $errors->has('email') ? 'is-invalid' : '' }}">
        @error('email')<span class="field-error">{{ $message }}</span>@enderror
        <label for="password">Password <small>(at least 12 characters)</small></label>
        <input id="password" name="password" type="password" autocomplete="new-password" required>
        @error('password')<span class="field-error">{{ $message }}</span>@enderror
        <label for="password_confirmation">Confirm password</label>
        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
        <p class="privacy-hint">We’ll use your email for sign-in, account verification, and password recovery.</p>
        <button class="auth-submit" type="submit">Create account <span aria-hidden="true">→</span></button>
    </form>
    <p class="auth-switch">Already have an account? <a href="{{ route('login') }}">Sign in</a></p>
@endsection
