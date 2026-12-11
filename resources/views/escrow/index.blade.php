@extends('auth.dashboard-layout')

@section('title', 'Escrow transactions | Airlipa')

@section('content')
    <div class="account-shell">
        @include('auth.partials.account-sidebar', ['user' => $user ?? auth()->user(), 'activeItem' => 'escrow'])

        <div class="account-workspace">
            @include('auth.partials.account-topbar', ['user' => $user ?? auth()->user(), 'pageTitle' => 'Escrow'])

            <main class="account-main escrow-main">
                <header class="escrow-page-header">
                    <div>
                        <p class="escrow-eyebrow">Secure conditional payments</p>
                        <h1>Escrow transactions</h1>
                        <p class="escrow-page-subtitle">Track agreements, payment progress and funds held in escrow.</p>
                    </div>
                    <a class="escrow-btn escrow-btn-primary" href="{{ route('escrow.create') }}">
                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                        New transaction
                    </a>
                </header>

                @if(session('status'))
                    <div class="escrow-alert escrow-alert-success" role="status">{{ session('status') }}</div>
                @endif
                @if($errors->any())
                    <div class="escrow-alert escrow-alert-error" role="alert">
                        <strong>Some filters need attention.</strong>
                        <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endif

                <section class="escrow-overview-grid" aria-label="Transaction summary">
                    <article class="escrow-metric-card">
                        <span class="escrow-metric-label">Active transactions</span>
                        <strong>{{ number_format($summary['active']) }}</strong>
                        <small>Across your current filters</small>
                    </article>
                    <article class="escrow-metric-card">
                        <span class="escrow-metric-label">Completed</span>
                        <strong>{{ number_format($summary['completed']) }}</strong>
                        <small>Successfully closed agreements</small>
                    </article>
                    <article class="escrow-metric-card escrow-metric-attention">
                        <span class="escrow-metric-label">Disputed</span>
                        <strong>{{ number_format($summary['disputed']) }}</strong>
                        <small>Requires a resolution</small>
                    </article>
                    <article class="escrow-metric-card escrow-metric-balance">
                        <span class="escrow-metric-label">Funds currently held</span>
                        @forelse($summary['fundsByCurrency'] as $balance)
                            <strong class="escrow-metric-currency">{{ $balance->currency }} {{ number_format((float) $balance->available_funds, 2) }}</strong>
                        @empty
                            <strong>—</strong>
                            <small>No held funds in this result set</small>
                        @endforelse
                        <small>Balances remain separated by currency</small>
                    </article>
                </section>

                <section class="escrow-card escrow-filter-card" aria-labelledby="transaction-filter-heading">
                    <div class="escrow-card-heading">
                        <div>
                            <h2 id="transaction-filter-heading">Find a transaction</h2>
                            <p>Search by reference, agreement, or participant. Narrow results by amount and date.</p>
                        </div>
                        @if(count($filters) > 0)
                            <a class="escrow-text-link" href="{{ route('escrow.index') }}">Clear filters</a>
                        @endif
                    </div>
                    <form method="GET" action="{{ route('escrow.index') }}" class="escrow-filters">
                        <label class="escrow-filter-search">
                            <span>Search</span>
                            <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Reference, title, email or party">
                        </label>
                        <label>
                            <span>Status</span>
                            <select name="status" aria-label="Filter by status">
                                <option value="">All statuses</option>
                                @foreach($statuses as $status)
                                    <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ \App\Enums\TransactionStatus::from($status)->label() }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>
                            <span>Industry</span>
                            <select name="industry" aria-label="Filter by industry">
                                <option value="">All industries</option>
                                @foreach($industries as $industry)
                                    <option value="{{ $industry }}" @selected(($filters['industry'] ?? '') === $industry)>{{ ucfirst(strtolower($industry)) }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>
                            <span>Currency</span>
                            <select name="currency" aria-label="Filter by currency">
                                <option value="">All currencies</option>
                                @foreach($currencies as $currency)
                                    <option value="{{ $currency }}" @selected(($filters['currency'] ?? '') === $currency)>{{ $currency }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>
                            <span>Created from</span>
                            <input type="date" name="created_from" value="{{ $filters['created_from'] ?? '' }}">
                        </label>
                        <label>
                            <span>Created to</span>
                            <input type="date" name="created_to" value="{{ $filters['created_to'] ?? '' }}">
                        </label>
                        <label>
                            <span>Minimum amount</span>
                            <input type="number" name="amount_min" min="0" step="0.01" value="{{ $filters['amount_min'] ?? '' }}" placeholder="0.00">
                        </label>
                        <label>
                            <span>Maximum amount</span>
                            <input type="number" name="amount_max" min="0" step="0.01" value="{{ $filters['amount_max'] ?? '' }}" placeholder="No limit">
                        </label>
                        <label>
                            <span>Sort by</span>
                            <select name="sort">
                                @foreach(['created_at' => 'Created date', 'amount' => 'Amount', 'status' => 'Status', 'funded_at' => 'Payment date'] as $sort => $label)
                                    <option value="{{ $sort }}" @selected(($filters['sort'] ?? 'created_at') === $sort)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>
                            <span>Order</span>
                            <select name="direction">
                                <option value="desc" @selected(($filters['direction'] ?? 'desc') === 'desc')>Newest first</option>
                                <option value="asc" @selected(($filters['direction'] ?? '') === 'asc')>Oldest first</option>
                            </select>
                        </label>
                        <div class="escrow-filter-actions">
                            <button type="submit" class="escrow-btn escrow-btn-primary">Apply filters</button>
                        </div>
                    </form>
                </section>

                <section class="escrow-card escrow-list-card" aria-labelledby="transaction-list-heading">
                    <div class="escrow-card-heading">
                        <div>
                            <h2 id="transaction-list-heading">All transactions</h2>
                            <p>{{ $transactions->total() }} {{ \Illuminate\Support\Str::plural('result', $transactions->total()) }} · Each balance is shown in its original currency.</p>
                        </div>
                        @if($transactions->total() > 0)
                            <span class="escrow-list-range">
                                {{ $transactions->firstItem() }}–{{ $transactions->lastItem() }} of {{ $transactions->total() }}
                            </span>
                        @endif
                    </div>

                    <div class="escrow-table-wrap">
                        <table class="escrow-table escrow-responsive-table">
                            <thead>
                                <tr>
                                    <th>Reference</th>
                                    <th>Buyer / payer</th>
                                    <th>Seller / provider</th>
                                    <th>Amount / fee</th>
                                    <th>Payment</th>
                                    <th>Release target</th>
                                    <th>Status / risk</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($transactions as $transaction)
                                    @php
                                        $payer = $transaction->parties->first(fn ($party) => in_array($party->role->value, ['BUYER', 'CLIENT'], true));
                                        $payee = $transaction->parties->first(fn ($party) => in_array($party->role->value, ['SELLER', 'PROVIDER', 'CONTRACTOR'], true));
                                        $funding = $transaction->fundings->sortByDesc('created_at')->first();
                                        $releaseTarget = $transaction->review_period_ends_at ?? $transaction->delivery_deadline_at;
                                    @endphp
                                    <tr>
                                        <td data-label="Reference">
                                            <a class="escrow-reference-link" href="{{ route('escrow.show', $transaction) }}">{{ $transaction->reference }}</a>
                                            <small>{{ $transaction->title }}</small>
                                            <small>{{ $transaction->created_at->format('d M Y') }}</small>
                                        </td>
                                        <td data-label="Buyer / payer">
                                            {{ $payer?->user?->name ?? $payer?->invitation_email ?? 'Not assigned' }}
                                        </td>
                                        <td data-label="Seller / provider">
                                            {{ $payee?->user?->name ?? $payee?->invitation_email ?? 'Invitation pending' }}
                                        </td>
                                        <td data-label="Amount / fee">
                                            <strong class="escrow-amount">{{ $transaction->currency }} {{ number_format((float) $transaction->amount, 2) }}</strong>
                                            <small>Fee {{ $transaction->currency }} {{ number_format((float) $transaction->fee_amount, 2) }}</small>
                                        </td>
                                        <td data-label="Payment">
                                            <span class="escrow-payment-label">{{ $funding?->status?->value ?? ($transaction->funded_amount > 0 ? 'Confirmed' : 'Not funded') }}</span>
                                            <small>{{ $transaction->currency }} {{ number_format((float) $transaction->funded_amount, 2) }} secured</small>
                                        </td>
                                        <td data-label="Release target">
                                            {{ $releaseTarget?->format('d M Y') ?? 'Not scheduled' }}
                                            @if($transaction->risk_level !== 'LOW')
                                                <small><span class="escrow-risk escrow-risk-{{ strtolower($transaction->risk_level) }}">{{ ucfirst(strtolower($transaction->risk_level)) }} risk</span></small>
                                            @endif
                                        </td>
                                        <td data-label="Status / risk">
                                            <span class="escrow-status escrow-status-{{ strtolower($transaction->status->value) }}">{{ $transaction->status->label() }}</span>
                                            @if($transaction->activeDispute)
                                                <small class="escrow-inline-warning">Active dispute</small>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="escrow-empty">
                                            <strong>No transactions match these filters.</strong>
                                            <span>Try adjusting your search or create a new escrow agreement.</span>
                                            <a class="escrow-btn escrow-btn-secondary" href="{{ route('escrow.create') }}">Create transaction</a>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    {{ $transactions->links() }}
                </section>
            </main>
        </div>
    </div>
@endsection
