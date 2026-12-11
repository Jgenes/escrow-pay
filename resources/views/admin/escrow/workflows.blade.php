@extends('auth.dashboard-layout')

@section('title', 'Workflows | Airlipa escrow admin')

@section('content')
    <div class="account-shell">
        @include('auth.partials.account-sidebar', ['user' => $user ?? auth()->user(), 'activeItem' => 'admin'])

        <div class="account-workspace">
            @include('auth.partials.account-topbar', ['user' => $user ?? auth()->user(), 'pageTitle' => 'Workflows'])

            <main class="account-main">
                <div class="account-heading">
                    <div>
                        <p>Escrow control center</p>
                        <h1>Workflows</h1>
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
                    <a href="{{ route('admin.escrow.risk') }}">Risk</a>
                    <a href="{{ route('admin.escrow.providers') }}">Providers</a>
                    <a class="escrow-admin-nav-active" href="{{ route('admin.escrow.workflows') }}">Workflows</a>
                    <a href="{{ route('admin.escrow.settlements') }}">Settlements</a>
                    <a href="{{ route('admin.escrow.templates') }}">Templates</a>
                    <a href="{{ route('admin.escrow.users') }}">Users</a>
                    <a href="{{ route('admin.escrow.audit') }}">Audit</a>
                </nav>

                <form method="POST" action="{{ route('admin.escrow.workflows.run') }}" class="escrow-filters">
                    @csrf
                    <button type="submit" class="escrow-btn escrow-btn-primary">Run workflow rules now</button>
                    <span class="escrow-wizard-hint">Also scheduled to run every minute.</span>
                </form>
                <div class="escrow-table-wrap">
                    <table class="escrow-table">
                        <thead><tr><th>Code</th><th>Rule</th><th>Trigger</th><th>Executions</th><th>Active</th></tr></thead>
                        <tbody>
                            @foreach($rules as $rule)
                                <tr>
                                    <td><code>{{ $rule->code }}</code></td>
                                    <td>{{ $rule->name }}</td>
                                    <td>{{ $rule->trigger_type }}</td>
                                    <td>{{ $rule->executions_count }}</td>
                                    <td>{{ $rule->is_active ? 'Yes' : 'No' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <h2 class="escrow-section-title">Recent executions</h2>
                <div class="escrow-table-wrap">
                    <table class="escrow-table">
                        <thead><tr><th>When</th><th>Rule</th><th>Transaction</th><th>Status</th><th>Context</th></tr></thead>
                        <tbody>
                            @forelse($executions as $execution)
                                <tr>
                                    <td>{{ $execution->executed_at->format('d M Y H:i') }}</td>
                                    <td>{{ $execution->rule->name }}</td>
                                    <td>{{ $execution->transaction?->reference ?? '—' }}</td>
                                    <td>{{ $execution->status }}</td>
                                    <td><code>{{ json_encode($execution->context) }}</code></td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="escrow-empty">No workflow executions yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </main>
        </div>
    </div>
@endsection
