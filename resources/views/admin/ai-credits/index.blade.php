@extends('layouts.admin')

@section('title', 'AI credit adjustments')

@section('content')
    <div class="page-heading admin-heading">
        <div><h1>AI credit adjustments</h1><p>Make a documented manual change to a learner’s available AI credits.</p></div>
    </div>

    @if (session('success'))<div class="auth-notice" role="status">{{ session('success') }}</div>@endif

    <section class="panel admin-panel admin-credit-adjustment">
        <div class="panel-heading"><div><h2>Adjust a learner balance</h2><p>Each adjustment adds an immutable ledger entry and an audit event.</p></div></div>
        <p class="admin-bulk-note">Recording an adjustment requires a current authenticator code. If your sign-in was more than 10 minutes ago, you’ll be asked to verify and then return here.</p>
        <form class="admin-credit-form" method="POST" action="{{ route('admin.ai-credits.store') }}">
            @csrf
            <label for="credit-user-email">Learner email
                <input id="credit-user-email" type="email" name="user_email" value="{{ old('user_email') }}" maxlength="180" required>
                @error('user_email')<span class="form-error">{{ $message }}</span>@enderror
            </label>
            <label for="credit-direction">Action
                <select id="credit-direction" name="direction" required>
                    <option value="add" @selected(old('direction', 'add') === 'add')>Add credits</option>
                    <option value="remove" @selected(old('direction') === 'remove')>Remove credits</option>
                </select>
                @error('direction')<span class="form-error">{{ $message }}</span>@enderror
            </label>
            <label for="credit-amount">Credits
                <input id="credit-amount" type="number" name="credits" value="{{ old('credits') }}" min="1" max="1000000" step="1" required>
                @error('credits')<span class="form-error">{{ $message }}</span>@enderror
            </label>
            <label class="admin-credit-reason" for="credit-reason">Reason
                <textarea id="credit-reason" name="reason" rows="3" minlength="10" maxlength="220" required>{{ old('reason') }}</textarea>
                @error('reason')<span class="form-error">{{ $message }}</span>@enderror
            </label>
            <p class="admin-bulk-note">A removal cannot reduce available credits below zero. Reserved credits are not changed. Adjustments are limited to 1,000,000 credits per operation.</p>
            <button class="primary-button" type="submit">Record adjustment</button>
        </form>
    </section>

    <section class="panel admin-panel admin-credit-history">
        <div class="panel-heading"><div><h2>Credit ledger</h2><p>Recent grants, charges, releases, and manual adjustments.</p></div></div>
        <form class="admin-filter" method="GET" action="{{ route('admin.ai-credits.index') }}">
            <label for="credit-search">Find learner</label>
            <input id="credit-search" type="search" name="search" value="{{ $search }}" maxlength="180" placeholder="Name or email">
            <button class="admin-outline-button" type="submit">Search</button>
        </form>
        <div class="admin-table-scroll"><table class="admin-table">
            <thead><tr><th>When</th><th>Learner</th><th>Entry</th><th>Available change</th><th>Reason or description</th><th>Recorded by</th></tr></thead>
            <tbody>
                @forelse ($entries as $entry)
                    <tr>
                        <td><time datetime="{{ $entry->created_at?->toIso8601String() }}">{{ $entry->created_at?->format('j M Y, H:i') }}</time></td>
                        <td>{{ $entry->user?->name ?? 'Deleted account' }}<small>{{ $entry->user?->email }}</small></td>
                        <td>{{ ucfirst($entry->entry_type) }}</td>
                        <td>{{ $entry->available_delta > 0 ? '+' : '' }}{{ number_format((int) $entry->available_delta) }}</td>
                        <td>{{ $entry->description ?? '—' }}</td>
                        <td>{{ $entry->actor?->name ?? ($entry->created_by ? 'Deleted staff account' : 'System') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="admin-empty"><strong>No credit ledger entries found</strong><span>New activity will appear here when a credit operation is recorded.</span></div></td></tr>
                @endforelse
            </tbody>
        </table></div>
        <div class="admin-pagination">{{ $entries->links() }}</div>
    </section>
@endsection
