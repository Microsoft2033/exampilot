@extends('layouts.auth')

@section('title', 'Sign in')

@section('content')

    <h2 class="auth-title">Sign in to your account</h2>
    <p class="auth-subtitle">Continue your learning journey.</p>
    <x-auth.social-providers />
    <form class="auth-form" method="POST" action="{{ route('login.store') }}">
        @csrf
        <label for="email">Email address</label>
        <input id="email" name="email" type="email" autocomplete="email" value="{{ old('email') }}" required autofocus class="{{ $errors->has('email') ? 'is-invalid' : '' }}">
        @error('email')<span class="field-error">{{ $message }}</span>@enderror
        <div class="password-label-row"><label for="password">Password</label><a href="{{ route('password.request') }}">Forgot password?</a></div>
        <input id="password" name="password" type="password" autocomplete="current-password" required>
        @error('password')<span class="field-error">{{ $message }}</span>@enderror
        <label class="remember-row"><input type="checkbox" name="remember" value="1"> <span>Keep me signed in</span></label>
        <button class="auth-submit" type="submit">Sign in </button>
    </form>
    <p class="auth-switch">New to ExamPilot? <a href="{{ route('register') }}">Create an account</a></p>
    <!-- <p class="auth-switch">ExamPilot staff? <a href="{{ route('admin.login') }}">Administrator sign in</a></p> -->
@endsection
