@extends('auth.dashboard-layout')

@section('title', 'Ledger | Airlipa escrow admin')

@section('content')
    <div class="account-shell">
        @include('auth.partials.account-sidebar', ['user' => $user ?? auth()->user(), 'activeItem' => 'admin'])

        <div class="account-workspace">
            @include('auth.partials.account-topbar', ['user' => $user ?? auth()->user(), 'pageTitle' => 'Ledger'])

            <main class="account-main">
                <div class="account-heading">
                    <div>
                        <p>Escrow control center</p>
                        <h1>Ledger</h1>
                    </div>
                </div>

                @if(session('status'))
                    <div class="escrow-alert escrow-alert-success">{{ session('status') }}</div>
                @endif

                <nav class="escrow-admin-nav">
                    <a href="{{ route('admin.escrow.index') }}">Overview</a>
                    <a href="{{ route('admin.escrow.transactions') }}">Transactions</a>
                    <a href="{{ route('admin.escrow.disputes') }}">Disputes</a>
                    <a class="escrow-admin-nav-active" href="{{ route('admin.escrow.ledger') }}">Ledger</a>
                    <a href="{{ route('admin.escrow.risk') }}">Risk</a>
                    <a href="{{ route('admin.escrow.providers') }}">Providers</a>
                    <a href="{{ route('admin.escrow.workflows') }}">Workflows</a>
                    <a href="{{ route('admin.escrow.settlements') }}">Settlements</a>
                    <a href="{{ route('admin.escrow.templates') }}">Templates</a>
                    <a href="{{ route('admin.escrow.users') }}">Users</a>
                    <a href="{{ route('admin.escrow.audit') }}">Audit</a>
                </nav>

                <p class="escrow-wizard-hint">Every financial operation posts a balanced journal entry. Posted entries are immutable; corrections are reversal entries.</p>
                @foreach($entries as $entry)
                    <article class="escrow-ledger-entry">
                        <header>
                            <strong>{{ $entry->entry_no }}</strong>
                            <span>{{ $entry->type->value }} &middot; {{ $entry->currency }} {{ number_format((float) $entry->total_amount, 2) }}</span>
                        </header>
                        <p>{{ $entry->description }}</p>
                        <table class="escrow-table escrow-table-compact">
                            <thead><tr><th>Account</th><th>Direction</th><th>Amount</th><th>Memo</th></tr></thead>
                            <tbody>
                                @foreach($entry->lines as $line)
                                    <tr>
                                        <td>{{ $line->account->code }}</td>
                                        <td>{{ $line->direction }}</td>
                                        <td>{{ number_format((float) $line->amount, 2) }}</td>
                                        <td>{{ $line->memo }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </article>
                @endforeach
                {{ $entries->links() }}
            </main>
        </div>
    </div>
@endsection
