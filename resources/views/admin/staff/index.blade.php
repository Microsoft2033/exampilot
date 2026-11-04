@extends('layouts.admin')

@section('title', 'Staff access')

@section('content')
    <div class="page-heading admin-heading">
        <div><h1>Staff access</h1><p>Assign only content editor or content reviewer access. Administrator privileges must be provisioned separately.</p></div>
    </div>
    <p class="admin-bulk-note">Changing staff access requires a current authenticator code. If your sign-in was more than 10 minutes ago, you’ll be asked to verify and then return here.</p>
    @if(session('status'))<div class="practice-availability" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="form-error" role="alert">{{ $errors->first() }}</div>@endif

    <section class="panel admin-panel">
        <form class="admin-filter" method="GET" action="{{ route('admin.staff.index') }}">
            <label for="staff-search">Filter by email</label>
            <input id="staff-search" type="search" name="email" value="{{ $search }}" maxlength="180">
            <button class="admin-outline-button" type="submit">Search</button>
        </form>
        <div class="admin-table-scroll">
            <table class="admin-table">
                <thead><tr><th>Staff account</th><th>Status</th><th>Current role</th><th>Change access</th></tr></thead>
                <tbody>
                    @forelse($users as $user)
                        <tr>
                            <td>{{ $user->name }}<small>{{ $user->email }}</small></td>
                            <td>{{ ucfirst($user->status) }}{{ $user->hasVerifiedEmail() ? ' · email verified' : ' · unverified' }}</td>
                            <td>{{ $user->roles->whereIn('name', ['content_editor', 'content_reviewer'])->pluck('label')->join(', ') ?: 'No scoped staff role' }}</td>
                            <td>
                                @if($user->hasRole('administrator'))
                                    Full administrator access cannot be changed here.
                                @else
                                    <form class="admin-form" method="POST" action="{{ route('admin.staff.access.update', $user) }}">
                                        @csrf
                                        <label for="staff-role-{{ $user->id }}">Role</label>
                                        <select id="staff-role-{{ $user->id }}" name="role" required>
                                            <option value="content_editor">Content editor</option>
                                            <option value="content_reviewer">Content reviewer</option>
                                            <option value="remove">Remove staff access</option>
                                            <option value="suspend">Suspend account and remove staff access</option>
                                        </select>
                                        <label for="staff-reason-{{ $user->id }}">Reason</label>
                                        <input id="staff-reason-{{ $user->id }}" name="reason" minlength="10" maxlength="500" required>
                                        <button class="admin-outline-button" type="submit">Apply change</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4"><div class="admin-empty"><strong>No accounts found</strong><span>Search for an existing account by email to grant or change scoped staff access.</span></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $users->links() }}
    </section>
@endsection
