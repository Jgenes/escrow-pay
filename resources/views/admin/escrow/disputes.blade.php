@extends('auth.dashboard-layout')

@section('title', 'Disputes | Airlipa escrow admin')

@section('content')
    <div class="account-shell">
        @include('auth.partials.account-sidebar', ['user' => $user ?? auth()->user(), 'activeItem' => 'admin'])

        <div class="account-workspace">
            @include('auth.partials.account-topbar', ['user' => $user ?? auth()->user(), 'pageTitle' => 'Disputes'])

            <main class="account-main">
                <div class="account-heading">
                    <div>
                        <p>Escrow control center</p>
                        <h1>Disputes</h1>
                    </div>
                </div>

                @if(session('status'))
                    <div class="escrow-alert escrow-alert-success">{{ session('status') }}</div>
                @endif

                <nav class="escrow-admin-nav">
                    <a href="{{ route('admin.escrow.index') }}">Overview</a>
                    <a href="{{ route('admin.escrow.transactions') }}">Transactions</a>
                    <a class="escrow-admin-nav-active" href="{{ route('admin.escrow.disputes') }}">Disputes</a>
                    <a href="{{ route('admin.escrow.ledger') }}">Ledger</a>
                    <a href="{{ route('admin.escrow.risk') }}">Risk</a>
                    <a href="{{ route('admin.escrow.providers') }}">Providers</a>
                    <a href="{{ route('admin.escrow.workflows') }}">Workflows</a>
                    <a href="{{ route('admin.escrow.settlements') }}">Settlements</a>
                    <a href="{{ route('admin.escrow.templates') }}">Templates</a>
                    <a href="{{ route('admin.escrow.users') }}">Users</a>
                    <a href="{{ route('admin.escrow.audit') }}">Audit</a>
                </nav>

                <div class="escrow-table-wrap">
                    <table class="escrow-table">
                        <thead><tr><th>ID</th><th>Transaction</th><th>Reason</th><th>Opened by</th><th>Officer</th><th>Status</th></tr></thead>
                        <tbody>
                            @forelse($disputes as $dispute)
                                <tr onclick="window.location='{{ route('escrow.show', $dispute->transaction) }}'" style="cursor:pointer">
                                    <td>#{{ $dispute->id }}</td>
                                    <td><code>{{ $dispute->transaction->reference }}</code></td>
                                    <td>{{ $dispute->reason_code }}</td>
                                    <td>{{ $dispute->opener->name }}</td>
                                    <td>{{ $dispute->assignee?->name ?? 'Unassigned' }}</td>
                                    <td><span class="escrow-status escrow-status-disputed">{{ $dispute->status->value }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="escrow-empty">No disputes.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $disputes->links() }}
            </main>
        </div>
    </div>
@endsection
