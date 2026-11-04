@extends('layouts.admin')

@section('title', 'Save recovery codes')

@section('content')
    <div class="page-heading admin-heading">
        <div><h1>Save your recovery codes</h1><p>These codes are shown once. Store them somewhere secure and separate from your password.</p></div>
    </div>
    <section class="panel admin-panel">
        <ol>
            @foreach($codes as $code)
                <li><code>{{ $code }}</code></li>
            @endforeach
        </ol>
        <p>Each code works once. Generating new codes invalidates this set.</p>
        <form method="POST" action="{{ route('admin.security.recovery-codes.acknowledge') }}">
            @csrf
            <button class="primary-button" type="submit">I’ve saved these codes</button>
        </form>
    </section>
@endsection
