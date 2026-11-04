@extends('layouts.admin')

@section('title', 'Account security')

@section('content')
    <div class="page-heading admin-heading">
        <div><h1>Account security</h1><p>Administrator sign-in is protected by an authenticator app.</p></div>
    </div>
    @if($errors->any())<div class="form-error" role="alert">{{ $errors->first() }}</div>@endif
    @if(session('status'))<div class="practice-availability" role="status">{{ session('status') }}</div>@endif
    <section class="panel admin-panel">
        <div class="panel-heading"><div><h2>Recovery codes</h2><p>{{ $remainingRecoveryCodes }} unused single-use codes remain. Regenerating them invalidates all current recovery codes.</p></div></div>
        <form class="admin-form" method="POST" action="{{ route('admin.security.recovery-codes.regenerate') }}">
            @csrf
            <label for="mfa-code">Current authenticator code
                <input id="mfa-code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" minlength="6" maxlength="6" required>
                @error('code')<span class="form-error">{{ $message }}</span>@enderror
            </label>
            <button class="admin-outline-button" type="submit">Generate new recovery codes</button>
        </form>
    </section>
@endsection
