@extends('layouts.auth')

@section('title', 'Administrator verification')

@section('content')
    <h2 class="auth-title">Verify it’s you</h2>
    <p class="auth-subtitle">Enter a code from your authenticator app or one of your single-use recovery codes.</p>
    @if($errors->any())<div class="form-error" role="alert">{{ $errors->first() }}</div>@endif
    <form class="auth-form" method="POST" action="{{ route('admin.mfa.complete') }}">
        @csrf
        <label for="code">Authenticator or recovery code</label>
        <input id="code" name="code" type="text" autocomplete="one-time-code" minlength="6" maxlength="32" required autofocus>
        <button class="auth-submit" type="submit">Verify and sign in</button>
    </form>
    <p class="auth-switch"><a href="{{ route('admin.login') }}">Start over</a></p>
@endsection
