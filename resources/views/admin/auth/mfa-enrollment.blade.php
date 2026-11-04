@extends('layouts.auth')

@section('title', 'Set up administrator MFA')

@section('content')
    <h2 class="auth-title">Secure your administrator account</h2>
    <p class="auth-subtitle">Add this key to an authenticator app, then enter its current six-digit code.</p>
    @if(session('status'))<div class="practice-availability" role="status">{{ session('status') }}</div>@endif
    <div class="panel" style="padding:16px; overflow-wrap:anywhere">
        <strong>Manual setup key</strong>
        <p><code>{{ $secret }}</code></p>
        <p>Account: {{ $user->email }}<br>Issuer: ExamPilot</p>
        <details>
            <summary>Authenticator setup URI</summary>
            <code>{{ $provisioningUri }}</code>
        </details>
    </div>
    @if($errors->any())<div class="form-error" role="alert">{{ $errors->first() }}</div>@endif
    <form class="auth-form" method="POST" action="{{ route('admin.mfa.complete') }}">
        @csrf
        <label for="code">Authenticator code</label>
        <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" minlength="6" maxlength="6" required autofocus>
        <button class="auth-submit" type="submit">Enable MFA and continue</button>
    </form>
@endsection
