@extends('layouts.auth')

@section('title', 'Sign in')

@section('content')
    <span class="eyebrow">Welcome back</span>
    <h2 class="auth-title">Sign in to your account</h2>
    <p class="auth-subtitle">Continue your learning journey.</p>
    @if (session('status'))<div class="auth-notice" role="status">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="auth-error-summary" role="alert">Please check the highlighted details and try again.</div>@endif
    <form class="auth-form" method="POST" action="{{ route('login.store') }}">
        @csrf
        <label for="email">Email address</label>
        <input id="email" name="email" type="email" autocomplete="email" value="{{ old('email') }}" required autofocus class="{{ $errors->has('email') ? 'is-invalid' : '' }}">
        @error('email')<span class="field-error">{{ $message }}</span>@enderror
        <div class="password-label-row"><label for="password">Password</label><a href="{{ route('password.request') }}">Forgot password?</a></div>
        <input id="password" name="password" type="password" autocomplete="current-password" required>
        @error('password')<span class="field-error">{{ $message }}</span>@enderror
        <label class="remember-row"><input type="checkbox" name="remember" value="1"> <span>Keep me signed in</span></label>
        <button class="auth-submit" type="submit">Sign in <span aria-hidden="true">→</span></button>
    </form>
    <p class="auth-switch">New to ExamPilot? <a href="{{ route('register') }}">Create an account</a></p>
@endsection
