@extends('auth.dashboard-layout')

@section('title', 'Providers | Airlipa escrow admin')

@section('content')
    <div class="account-shell">
        @include('auth.partials.account-sidebar', ['user' => $user ?? auth()->user(), 'activeItem' => 'admin'])

        <div class="account-workspace">
            @include('auth.partials.account-topbar', ['user' => $user ?? auth()->user(), 'pageTitle' => 'Providers'])

            <main class="account-main">
                <div class="account-heading">
                    <div>
                        <p>Escrow control center</p>
                        <h1>Providers</h1>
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
                    <a class="escrow-admin-nav-active" href="{{ route('admin.escrow.providers') }}">Providers</a>
                    <a href="{{ route('admin.escrow.workflows') }}">Workflows</a>
                    <a href="{{ route('admin.escrow.settlements') }}">Settlements</a>
                    <a href="{{ route('admin.escrow.templates') }}">Templates</a>
                    <a href="{{ route('admin.escrow.users') }}">Users</a>
                    <a href="{{ route('admin.escrow.audit') }}">Audit</a>
                </nav>

                <p class="escrow-wizard-hint">Only enabled providers accept traffic. Adapters without credentials refuse to operate — the platform never fabricates payment results. See docs/payment-providers.md for the integration gap analysis.</p>
                <div class="escrow-table-wrap">
                    <table class="escrow-table">
                        <thead><tr><th>Code</th><th>Name</th><th>Driver</th><th>Capabilities</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach($providers as $provider)
                                <tr>
                                    <td><code>{{ $provider->code }}</code></td>
                                    <td>{{ $provider->name }}</td>
                                    <td>{{ $provider->driver }}</td>
                                    <td>{{ collect($provider->capabilities)->join(', ') }}</td>
                                    <td>{{ $provider->is_active ? 'Registered' : 'Registered (disabled)' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </main>
        </div>
    </div>
@endsection
