@extends('auth.dashboard-layout')

@section('title', 'Transactions | Airlipa escrow admin')

@section('content')
    <div class="account-shell">
        @include('auth.partials.account-sidebar', ['user' => $user ?? auth()->user(), 'activeItem' => 'admin'])

        <div class="account-workspace">
            @include('auth.partials.account-topbar', ['user' => $user ?? auth()->user(), 'pageTitle' => 'Transactions'])

            <main class="account-main">
                <div class="account-heading">
                    <div>
                        <p>Escrow control center</p>
                        <h1>Transactions</h1>
                    </div>
                </div>

                @if(session('status'))
                    <div class="escrow-alert escrow-alert-success">{{ session('status') }}</div>
                @endif

                <nav class="escrow-admin-nav">
                    <a href="{{ route('admin.escrow.index') }}">Overview</a>
                    <a class="escrow-admin-nav-active" href="{{ route('admin.escrow.transactions') }}">Transactions</a>
                    <a href="{{ route('admin.escrow.disputes') }}">Disputes</a>
                    <a href="{{ route('admin.escrow.ledger') }}">Ledger</a>
                    <a href="{{ route('admin.escrow.risk') }}">Risk</a>
                    <a href="{{ route('admin.escrow.providers') }}">Providers</a>
                    <a href="{{ route('admin.escrow.workflows') }}">Workflows</a>
                    <a href="{{ route('admin.escrow.settlements') }}">Settlements</a>
                    <a href="{{ route('admin.escrow.templates') }}">Templates</a>
                    <a href="{{ route('admin.escrow.users') }}">Users</a>
                    <a href="{{ route('admin.escrow.audit') }}">Audit</a>
                </nav>

                <form method="GET" class="escrow-filters">
                    <input type="search" name="search" value="{{ request('search') }}" placeholder="Search reference or title">
                    <button type="submit" class="escrow-btn escrow-btn-primary">Search</button>
                </form>
                <div class="escrow-table-wrap">
                    <table class="escrow-table">
                        <thead><tr><th>Reference</th><th>Title</th><th>Creator</th><th>Amount</th><th>Funded</th><th>Status</th></tr></thead>
                        <tbody>
                            @forelse($transactions as $transaction)
                                <tr onclick="window.location='{{ route('escrow.show', $transaction) }}'" style="cursor:pointer">
                                    <td><code>{{ $transaction->reference }}</code></td>
                                    <td>{{ $transaction->title }}</td>
                                    <td>{{ $transaction->creator->name }}</td>
                                    <td>{{ $transaction->currency }} {{ number_format((float) $transaction->amount, 2) }}</td>
                                    <td>{{ number_format((float) $transaction->funded_amount, 2) }}</td>
                                    <td><span class="escrow-status escrow-status-{{ strtolower($transaction->status->value) }}">{{ $transaction->status->label() }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="escrow-empty">No transactions found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $transactions->links() }}
            </main>
        </div>
    </div>
@endsection
