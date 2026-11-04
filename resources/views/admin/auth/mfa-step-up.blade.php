@extends('layouts.auth')

@section('title', 'Confirm administrator access')

@section('content')
    <h2 class="auth-title">Confirm it’s you</h2>
    <p class="auth-subtitle">A current authenticator code is required before this sensitive action. This confirmation lasts 10 minutes.</p>
    @if($errors->any())<div class="form-error" role="alert">{{ $errors->first() }}</div>@endif
    <form class="auth-form" method="POST" action="{{ route('admin.security.step-up.verify') }}">
        @csrf
        <label for="code">Authenticator code</label>
        <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" minlength="6" maxlength="6" required autofocus>
        <button class="auth-submit" type="submit">Confirm and continue</button>
    </form>
@endsection
