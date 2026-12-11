@extends('auth.dashboard-layout')

@section('title', 'Risk | Airlipa escrow admin')

@section('content')
    <div class="account-shell">
        @include('auth.partials.account-sidebar', ['user' => $user ?? auth()->user(), 'activeItem' => 'admin'])

        <div class="account-workspace">
            @include('auth.partials.account-topbar', ['user' => $user ?? auth()->user(), 'pageTitle' => 'Risk'])

            <main class="account-main">
                <div class="account-heading">
                    <div>
                        <p>Escrow control center</p>
                        <h1>Risk</h1>
                    </div>
                </div>

                @if(session('status'))
                    <div class="escrow-alert escrow-alert-success">{{ session('status') }}</div>
                @endif

                <nav class="escrow-admin-nav">
                    <a href="{{ route('admin.escrow.index') }}">Overview</a>
                    <a href="{{ route('admin.escrow.transactions') }}">Transactions</a>
                    <a href="{{ route('admin.escrow.disputes') }}">Disputes</a>
                    <a href="{{ route('admin.escrow.ledger') }}">Ledger</a>
                    <a class="escrow-admin-nav-active" href="{{ route('admin.escrow.risk') }}">Risk</a>
                    <a href="{{ route('admin.escrow.providers') }}">Providers</a>
                    <a href="{{ route('admin.escrow.workflows') }}">Workflows</a>
                    <a href="{{ route('admin.escrow.settlements') }}">Settlements</a>
                    <a href="{{ route('admin.escrow.templates') }}">Templates</a>
                    <a href="{{ route('admin.escrow.users') }}">Users</a>
                    <a href="{{ route('admin.escrow.audit') }}">Audit</a>
                </nav>

                <div class="escrow-table-wrap">
                    <table class="escrow-table">
                        <thead><tr><th>ID</th><th>Transaction</th><th>Level</th><th>Score</th><th>Triggered rules</th><th>Status</th><th>Action</th></tr></thead>
                        <tbody>
                            @forelse($assessments as $assessment)
                                <tr>
                                    <td>#{{ $assessment->id }}</td>
                                    <td>{{ $assessment->transaction?->reference ?? '—' }}</td>
                                    <td><span class="escrow-risk escrow-risk-{{ strtolower($assessment->level->value) }}">{{ $assessment->level->value }}</span></td>
                                    <td>{{ $assessment->score }}</td>
                                    <td>{{ collect($assessment->triggered_rules)->pluck('rule')->join(', ') ?: 'none' }}</td>
                                    <td>{{ $assessment->status }}</td>
                                    <td>
                                        @if($assessment->status === 'REVIEW')
                                            <form method="POST" action="{{ route('admin.escrow.risk.clear', $assessment) }}">
                                                @csrf
                                                <input type="text" name="notes" placeholder="Review notes" required>
                                                <button type="submit" class="escrow-btn escrow-btn-secondary">Clear</button>
                                            </form>
                                        @else
                                            —
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="escrow-empty">No risk assessments yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $assessments->links() }}
            </main>
        </div>
    </div>
@endsection
