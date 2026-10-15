@extends('layouts.workspace')

@section('title', 'Profile')

@section('content')
    <div class="page-heading"><div><span class="eyebrow">Your account</span><h1>Profile</h1><p>Manage the details used for your ExamPilot account.</p></div></div>
    <section class="panel profile-panel">
        @if (session('status'))<div class="auth-notice" role="status">{{ session('status') }}</div>@endif
        <form class="auth-form" method="POST" action="{{ route('profile.update') }}">
            @csrf
            @method('PUT')
            <label for="name">Full name</label>
            <input id="name" name="name" type="text" autocomplete="name" value="{{ old('name', auth()->user()->name) }}" required>
            @error('name')<span class="field-error">{{ $message }}</span>@enderror
            <label for="email">Email address</label>
            <input id="email" type="email" value="{{ auth()->user()->email }}" disabled>
            <span class="profile-email-status">Email verified {{ auth()->user()->email_verified_at->format('j M Y') }}</span>
            <button class="auth-submit" type="submit">Save profile</button>
        </form>
    </section>
@endsection
