@extends('auth.dashboard-layout')

@section('title', 'Audit | Airlipa escrow admin')

@section('content')
    <div class="account-shell">
        @include('auth.partials.account-sidebar', ['user' => $user ?? auth()->user(), 'activeItem' => 'admin'])

        <div class="account-workspace">
            @include('auth.partials.account-topbar', ['user' => $user ?? auth()->user(), 'pageTitle' => 'Audit'])

            <main class="account-main escrow-main">
                <div class="account-heading">
                    <div>
                        <p>Escrow control center</p>
                        <h1>Audit</h1>
                    </div>
                </div>

                @if(session('status'))
                    <div class="escrow-alert escrow-alert-success">{{ session('status') }}</div>
                @endif

                @include('admin.escrow.partials.navigation', ['active' => 'audit'])

                <form method="GET" class="escrow-filters">
                    <input type="search" name="action" value="{{ request('action') }}" placeholder="Filter by action">
                    <button type="submit" class="escrow-btn escrow-btn-primary">Filter</button>
                </form>
                <div class="escrow-table-wrap">
                    <table class="escrow-table">
                        <thead><tr><th>When</th><th>User</th><th>Action</th><th>Reason</th><th>IP</th></tr></thead>
                        <tbody>
                            @forelse($logs as $log)
                                <tr>
                                    <td>{{ $log->created_at->format('d M Y H:i:s') }}</td>
                                    <td>{{ $log->user?->name ?? 'system' }}</td>
                                    <td><code>{{ $log->action }}</code></td>
                                    <td>{{ $log->reason ?? '—' }}</td>
                                    <td>{{ $log->ip_address ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="escrow-empty">No audit records yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $logs->links() }}
            </main>
        </div>
    </div>
@endsection
