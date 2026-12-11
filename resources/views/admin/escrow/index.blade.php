@extends('auth.dashboard-layout')

@section('title', 'Escrow control center | Airlipa')

@section('content')
    <div class="account-shell">
        @include('auth.partials.account-sidebar', ['user' => $user ?? auth()->user(), 'activeItem' => 'admin'])

        <div class="account-workspace">
            @include('auth.partials.account-topbar', ['user' => $user ?? auth()->user(), 'pageTitle' => 'Escrow admin'])

            <main class="account-main">
                <div class="account-heading">
                    <div>
                        <p>Platform operations</p>
                        <h1>Escrow control center</h1>
                    </div>
                </div>

                @if(session('status'))
                    <div class="escrow-alert escrow-alert-success">{{ session('status') }}</div>
                @endif

                <nav class="escrow-admin-nav">
                    <a class="escrow-admin-nav-active" href="{{ route('admin.escrow.index') }}">Overview</a>
                    <a href="{{ route('admin.escrow.transactions') }}">Transactions</a>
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

                <section class="escrow-stat-grid">
                    <article class="account-stat-card"><span class="account-stat-label">Total transaction volume</span><strong>{{ number_format((float) $metrics['total_volume'], 2) }}</strong><small>All live agreements</small></article>
                    <article class="account-stat-card"><span class="account-stat-label">Secured funds (net)</span><strong>{{ number_format((float) $metrics['secured_funds'], 2) }}</strong><small>Held in escrow</small></article>
                    <article class="account-stat-card"><span class="account-stat-label">Awaiting funding</span><strong>{{ $metrics['pending_funding'] }}</strong><small>Transactions</small></article>
                    <article class="account-stat-card"><span class="account-stat-label">Disputed</span><strong>{{ $metrics['disputed'] }}</strong><small>Require attention</small></article>
                    <article class="account-stat-card"><span class="account-stat-label">Released</span><strong>{{ number_format((float) $metrics['released'], 2) }}</strong><small>Since inception</small></article>
                    <article class="account-stat-card"><span class="account-stat-label">Refunded</span><strong>{{ number_format((float) $metrics['refunded'], 2) }}</strong><small>Since inception</small></article>
                    <article class="account-stat-card"><span class="account-stat-label">Platform fees</span><strong>{{ number_format((float) $metrics['platform_fees'], 2) }}</strong><small>Accrued</small></article>
                    <article class="account-stat-card"><span class="account-stat-label">Risk reviews</span><strong>{{ $metrics['risk_reviews'] }}</strong><small>Pending clearance</small></article>
                </section>

                <h2 class="escrow-section-title">Recent transactions</h2>
                <div class="escrow-table-wrap">
                    <table class="escrow-table">
                        <thead><tr><th>Reference</th><th>Title</th><th>Creator</th><th>Amount</th><th>Status</th><th>Risk</th></tr></thead>
                        <tbody>
                            @foreach($recentTransactions as $transaction)
                                <tr onclick="window.location='{{ route('escrow.show', $transaction) }}'" style="cursor:pointer">
                                    <td><code>{{ $transaction->reference }}</code></td>
                                    <td>{{ $transaction->title }}</td>
                                    <td>{{ $transaction->creator->name }}</td>
                                    <td>{{ $transaction->currency }} {{ number_format((float) $transaction->amount, 2) }}</td>
                                    <td><span class="escrow-status escrow-status-{{ strtolower($transaction->status->value) }}">{{ $transaction->status->label() }}</span></td>
                                    <td><span class="escrow-risk escrow-risk-{{ strtolower($transaction->risk_level) }}">{{ $transaction->risk_level }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </main>
        </div>
    </div>
@endsection
