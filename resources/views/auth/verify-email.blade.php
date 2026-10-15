@extends('layouts.auth')

@section('title', 'Verify your email')

@section('content')
    <span class="eyebrow">One last step</span>
    <h2 class="auth-title">Verify your email</h2>
    <p class="auth-subtitle">We sent a verification link to <strong>{{ auth()->user()->email }}</strong>. Open it to access your student workspace.</p>
    @if (session('status'))<div class="auth-notice" role="status">{{ session('status') }}</div>@endif
    <form class="auth-form" method="POST" action="{{ route('verification.send') }}">
        @csrf
        <button class="auth-submit" type="submit">Send a new link <span aria-hidden="true">→</span></button>
    </form>
    <form class="auth-signout" method="POST" action="{{ route('logout') }}">@csrf<button type="submit">Sign out</button></form>
@endsection
