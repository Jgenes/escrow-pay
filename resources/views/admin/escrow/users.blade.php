@extends('auth.dashboard-layout')

@section('title', 'Users and roles | Airlipa')

@section('content')
    <div class="account-shell">
        @include('auth.partials.account-sidebar', ['user' => $user ?? auth()->user(), 'activeItem' => 'admin'])

        <div class="account-workspace">
            @include('auth.partials.account-topbar', ['user' => $user ?? auth()->user(), 'pageTitle' => 'Escrow admin'])

            <main class="account-main">
                <div class="account-heading">
                    <div>
                        <p>Platform operations</p>
                        <h1>Users, roles and verification</h1>
                    </div>
                </div>

                @if(session('status'))
                    <div class="escrow-alert escrow-alert-success">{{ session('status') }}</div>
                @endif

                @if($errors->any())
                    <div class="escrow-alert escrow-alert-danger">
                        <ul class="escrow-form-errors">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <nav class="escrow-admin-nav">
                    <a href="{{ route('admin.escrow.index') }}">Overview</a>
                    <a href="{{ route('admin.escrow.transactions') }}">Transactions</a>
                    <a href="{{ route('admin.escrow.disputes') }}">Disputes</a>
                    <a href="{{ route('admin.escrow.ledger') }}">Ledger</a>
                    <a href="{{ route('admin.escrow.risk') }}">Risk</a>
                    <a href="{{ route('admin.escrow.providers') }}">Providers</a>
                    <a href="{{ route('admin.escrow.workflows') }}">Workflows</a>
                    <a href="{{ route('admin.escrow.settlements') }}">Settlements</a>
                    <a href="{{ route('admin.escrow.templates') }}">Templates</a>
                    <a class="escrow-admin-nav-active" href="{{ route('admin.escrow.users') }}">Users</a>
                    <a href="{{ route('admin.escrow.audit') }}">Audit</a>
                </nav>

                <form method="GET" action="{{ route('admin.escrow.users') }}" class="escrow-filters">
                    <input class="escrow-input" type="search" name="q" value="{{ $search }}" placeholder="Search name or email" aria-label="Search users">
                    <button class="escrow-btn escrow-btn-secondary" type="submit">Search</button>
                </form>

                <div class="escrow-table-wrap">
                    <table class="escrow-table">
                        <thead>
                            <tr>
                                <th scope="col">User</th>
                                <th scope="col">Role</th>
                                <th scope="col">Verification</th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($users as $account)
                                <tr>
                                    <td>
                                        <strong>{{ $account->name }}</strong><br>
                                        <small class="escrow-muted">{{ $account->email }}</small>
                                    </td>
                                    <td>
                                        @if(auth()->id() === $account->id)
                                            <span class="escrow-chip escrow-chip-neutral">{{ $account->role->value }}</span>
                                        @else
                                            <form method="POST" action="{{ route('admin.escrow.users.role', $account) }}">
                                                @csrf
                                                @method('PATCH')
                                                <select class="escrow-select" name="role" aria-label="Role for {{ $account->name }}">
                                                    @foreach($roles as $role)
                                                        <option value="{{ $role->value }}" @selected($account->role === $role)>{{ $role->value }}</option>
                                                    @endforeach
                                                </select>
                                                <button class="escrow-btn escrow-btn-secondary escrow-btn-sm" type="submit">Update role</button>
                                            </form>
                                        @endif
                                    </td>
                                    <td>
                                        @php($profile = $account->verificationProfiles->first())
                                        @if($profile)
                                            <span class="escrow-chip escrow-chip-{{ strtolower($profile->status) === 'approved' ? 'success' : (strtolower($profile->status) === 'rejected' ? 'danger' : 'warning') }}">
                                                {{ $profile->type }} · {{ $profile->status }}
                                            </span>
                                        @else
                                            <span class="escrow-chip escrow-chip-neutral">No profile</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($profile && $profile->status !== 'APPROVED')
                                            <form method="POST" action="{{ route('admin.escrow.users.verification', $account) }}">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="status" value="APPROVED">
                                                <button class="escrow-btn escrow-btn-primary escrow-btn-sm" type="submit">Approve</button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.escrow.users.verification', $account) }}">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="status" value="REJECTED">
                                                <button class="escrow-btn escrow-btn-secondary escrow-btn-sm" type="submit">Reject</button>
                                            </form>
                                        @elseif($profile)
                                            <span class="escrow-muted">Reviewed {{ $profile->reviewed_at?->diffForHumans() }}</span>
                                        @else
                                            <span class="escrow-muted">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4">No users matched the search.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{ $users->links() }}
            </main>
        </div>
    </div>
@endsection
