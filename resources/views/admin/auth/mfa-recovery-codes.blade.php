@extends('layouts.auth')

@section('title', 'Save recovery codes')

@section('content')
    <h2 class="auth-title">Save your recovery codes</h2>
    <p class="auth-subtitle">Each code works once if you lose access to your authenticator. This list is shown only now.</p>

    <div class="panel" aria-label="One-time recovery codes">
        <ul>
            @foreach ($codes as $code)
                <li><code>{{ $code }}</code></li>
            @endforeach
        </ul>
    </div>

    <p class="privacy-hint">Store these codes somewhere private and separate from your password. Using a recovery code will require setting up your authenticator again.</p>
    <a class="auth-submit" href="{{ route('admin.dashboard') }}">Continue to administration</a>
@endsection
