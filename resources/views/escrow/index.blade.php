@extends('auth.dashboard-layout')

@section('title', 'Escrow transactions | Airlipa')

@section('content')
    <div class="account-shell">
        @include('auth.partials.account-sidebar', ['user' => $user ?? auth()->user(), 'activeItem' => 'escrow'])

        <div class="account-workspace">
            @include('auth.partials.account-topbar', ['user' => $user ?? auth()->user(), 'pageTitle' => 'Escrow'])

            <main class="account-main">
                <div class="account-heading">
                    <div>
                        <p>Secure conditional payments</p>
                        <h1>Escrow transactions</h1>
                    </div>
                    <a class="account-chat-button" href="{{ route('escrow.create') }}">
                        <svg viewBox="0 0 24 24" fill="none"><path d="M12 5v14M5 12h14"/></svg>
                        New transaction
                    </a>
                </div>

                @if(session('status'))
                    <div class="escrow-alert escrow-alert-success">{{ session('status') }}</div>
                @endif

                <form method="GET" action="{{ route('escrow.index') }}" class="escrow-filters">
                    <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Search reference or title" aria-label="Search transactions">
                    <select name="status" aria-label="Filter by status">
                        <option value="">All statuses</option>
                        @foreach($statuses as $status)
                            <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ \App\Enums\TransactionStatus::from($status)->label() }}</option>
                        @endforeach
                    </select>
                    <select name="industry" aria-label="Filter by industry">
                        <option value="">All industries</option>
                        @foreach($industries as $industry)
                            <option value="{{ $industry }}" @selected(($filters['industry'] ?? '') === $industry)>{{ ucfirst(strtolower($industry)) }}</option>
                        @endforeach
                    </select>
                    <select name="currency" aria-label="Filter by currency">
                        <option value="">All currencies</option>
                        @foreach($currencies as $currency)
                            <option value="{{ $currency }}" @selected(($filters['currency'] ?? '') === $currency)>{{ $currency }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="escrow-btn escrow-btn-primary">Filter</button>
                </form>

                <div class="escrow-table-wrap">
                    <table class="escrow-table">
                        <thead>
                            <tr>
                                <th>Reference</th>
                                <th>Transaction</th>
                                <th>Parties</th>
                                <th>Amount</th>
                                <th>Funded</th>
                                <th>Status</th>
                                <th>Created</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($transactions as $transaction)
                                <tr onclick="window.location='{{ route('escrow.show', $transaction) }}'" style="cursor:pointer">
                                    <td><code>{{ $transaction->reference }}</code></td>
                                    <td>
                                        <strong>{{ $transaction->title }}</strong>
                                        <small>{{ ucfirst(strtolower($transaction->industry)) }} &middot; {{ $transaction->transaction_type }}</small>
                                    </td>
                                    <td>
                                        {{ $transaction->parties->pluck('user.name')->filter()->join(', ') ?: 'Invitations pending' }}
                                    </td>
                                    <td>{{ $transaction->currency }} {{ number_format((float) $transaction->amount, 2) }}</td>
                                    <td>
                                        <div class="escrow-progress"><span style="width: {{ $transaction->fundingProgressPercent() }}%"></span></div>
                                        <small>{{ $transaction->fundingProgressPercent() }}%</small>
                                    </td>
                                    <td><span class="escrow-status escrow-status-{{ strtolower($transaction->status->value) }}">{{ $transaction->status->label() }}</span></td>
                                    <td>{{ $transaction->created_at->format('d M Y') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="escrow-empty">No transactions yet. Create your first escrow agreement to get started.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{ $transactions->links() }}
            </main>
        </div>
    </div>
@endsection
