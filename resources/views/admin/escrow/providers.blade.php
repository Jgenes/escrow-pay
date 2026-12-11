@extends('auth.dashboard-layout')

@section('title', 'Providers | Airlipa escrow admin')

@section('content')
    <div class="account-shell">
        @include('auth.partials.account-sidebar', ['user' => $user ?? auth()->user(), 'activeItem' => 'admin'])

        <div class="account-workspace">
            @include('auth.partials.account-topbar', ['user' => $user ?? auth()->user(), 'pageTitle' => 'Providers'])

            <main class="account-main escrow-main">
                <div class="account-heading">
                    <div>
                        <p>Escrow control center</p>
                        <h1>Providers</h1>
                    </div>
                </div>

                @if(session('status'))
                    <div class="escrow-alert escrow-alert-success">{{ session('status') }}</div>
                @endif

                @include('admin.escrow.partials.navigation', ['active' => 'providers'])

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
