@extends('layouts.auth')

@section('title', 'Administrator sign in')

@section('content')
    <h2 class="auth-title">Administrator sign in</h2>
    <p class="auth-subtitle">Access ExamPilot administration tools.</p>
    <form class="auth-form" method="POST" action="{{ route('admin.login.store') }}">
        @csrf
        <label for="email">Administrator email</label>
        <input id="email" name="email" type="email" autocomplete="username" value="{{ old('email') }}" required autofocus>
        <label for="password">Password</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required>
        <button class="auth-submit" type="submit">Sign in to admin</button>
    </form>
    <p class="auth-switch"><a href="{{ route('login') }}">Student sign in</a></p>
@endsection
