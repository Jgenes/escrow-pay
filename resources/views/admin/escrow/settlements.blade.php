@extends('auth.dashboard-layout')

@section('title', 'Settlements | Airlipa escrow admin')

@section('content')
    <div class="account-shell">
        @include('auth.partials.account-sidebar', ['user' => $user ?? auth()->user(), 'activeItem' => 'admin'])

        <div class="account-workspace">
            @include('auth.partials.account-topbar', ['user' => $user ?? auth()->user(), 'pageTitle' => 'Settlements'])

            <main class="account-main">
                <div class="account-heading">
                    <div>
                        <p>Escrow control center</p>
                        <h1>Settlements</h1>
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
                    <a href="{{ route('admin.escrow.workflows') }}">Workflows</a>
                    <a class="escrow-admin-nav-active" href="{{ route('admin.escrow.settlements') }}">Settlements</a>
                    <a href="{{ route('admin.escrow.templates') }}">Templates</a>
                    <a href="{{ route('admin.escrow.users') }}">Users</a>
                    <a href="{{ route('admin.escrow.audit') }}">Audit</a>
                </nav>

                <div class="escrow-table-wrap">
                    <table class="escrow-table">
                        <thead><tr><th>ID</th><th>Release</th><th>Provider</th><th>Amount</th><th>Status</th><th>Settled at</th></tr></thead>
                        <tbody>
                            @forelse($settlements as $settlement)
                                <tr>
                                    <td>#{{ $settlement->id }}</td>
                                    <td>{{ $settlement->escrow_release_id }}</td>
                                    <td>{{ $settlement->provider_code }}</td>
                                    <td>{{ $settlement->currency }} {{ number_format((float) $settlement->amount, 2) }}</td>
                                    <td>{{ $settlement->status }}</td>
                                    <td>{{ $settlement->settled_at?->format('d M Y H:i') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="escrow-empty">No settlements yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $settlements->links() }}
                <h2 class="escrow-section-title">Reconciliation records</h2>
                <div class="escrow-table-wrap">
                    <table class="escrow-table">
                        <thead><tr><th>Provider</th><th>Reference</th><th>Provider amount</th><th>Internal amount</th><th>Status</th></tr></thead>
                        <tbody>
                            @forelse($reconciliations as $record)
                                <tr>
                                    <td>{{ $record->provider_code }}</td>
                                    <td><code>{{ $record->external_reference }}</code></td>
                                    <td>{{ number_format((float) $record->provider_amount, 2) }}</td>
                                    <td>{{ number_format((float) $record->internal_amount, 2) }}</td>
                                    <td>{{ $record->status }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="escrow-empty">No reconciliation records yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </main>
        </div>
    </div>
@endsection
