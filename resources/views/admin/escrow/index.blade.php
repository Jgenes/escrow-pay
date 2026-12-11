@extends('auth.dashboard-layout')

@section('title', 'Escrow operations | Airlipa')

@section('content')
    <div class="account-shell">
        @include('auth.partials.account-sidebar', ['user' => $user ?? auth()->user(), 'activeItem' => 'admin'])

        <div class="account-workspace">
            @include('auth.partials.account-topbar', ['user' => $user ?? auth()->user(), 'pageTitle' => 'Escrow operations'])

            <main class="account-main escrow-main">
                <header class="escrow-page-header">
                    <div>
                        <p class="escrow-eyebrow">Operational oversight · {{ now()->format('l, d M Y') }}</p>
                        <h1>Escrow control center</h1>
                        <p class="escrow-page-subtitle">A live view of transaction flow, safeguarded funds and cases requiring attention.</p>
                    </div>
                    <a class="escrow-btn escrow-btn-secondary" href="{{ route('admin.escrow.transactions') }}">View all transactions</a>
                </header>

                @if(session('status'))
                    <div class="escrow-alert escrow-alert-success" role="status">{{ session('status') }}</div>
                @endif

                @include('admin.escrow.partials.navigation', ['active' => 'overview'])

                <section class="escrow-overview-grid escrow-admin-metrics" aria-label="Escrow operations metrics">
                    <article class="escrow-metric-card">
                        <span class="escrow-metric-label">Active transactions</span>
                        <strong>{{ number_format($metrics['active_transactions']) }}</strong>
                        <small>Open agreements in progress</small>
                    </article>
                    <article class="escrow-metric-card">
                        <span class="escrow-metric-label">Awaiting funding</span>
                        <strong>{{ number_format($metrics['pending_funding']) }}</strong>
                        <small>Payment not yet confirmed</small>
                    </article>
                    <article class="escrow-metric-card escrow-metric-attention">
                        <span class="escrow-metric-label">Open disputes</span>
                        <strong>{{ number_format($openDisputes) }}</strong>
                        <small><a href="{{ route('admin.escrow.disputes') }}">Review dispute cases</a></small>
                    </article>
                    <article class="escrow-metric-card">
                        <span class="escrow-metric-label">Risk reviews</span>
                        <strong>{{ number_format($riskReviews) }}</strong>
                        <small><a href="{{ route('admin.escrow.risk') }}">View compliance queue</a></small>
                    </article>
                    <article class="escrow-metric-card">
                        <span class="escrow-metric-label">Completed transactions</span>
                        <strong>{{ number_format($metrics['completed']) }}</strong>
                        <small>All-time completed agreements</small>
                    </article>
                    <article class="escrow-metric-card">
                        <span class="escrow-metric-label">Escrow success rate</span>
                        <strong>{{ $metrics['success_rate'] !== null ? number_format($metrics['success_rate'], 1).'%' : '—' }}</strong>
                        <small>Of closed transactions</small>
                    </article>
                </section>

                <section class="escrow-dashboard-grid" aria-label="Financial and transaction performance">
                    <article class="escrow-card">
                        <div class="escrow-card-heading">
                            <div>
                                <h2>Transaction volume</h2>
                                <p>Monthly agreement value · currencies are charted separately</p>
                            </div>
                            <span class="escrow-period-label">Last 6 months</span>
                        </div>
                        @forelse($monthlyVolumeChart as $currency => $months)
                            <div class="escrow-volume-series">
                                <h3>{{ $currency }} volume</h3>
                                <div class="escrow-volume-chart" role="img" aria-label="{{ $currency }} transaction volume for the last six months">
                                    @foreach($months as $month)
                                        <div class="escrow-volume-column">
                                            <div class="escrow-volume-track">
                                                <span style="height: {{ $month['width'] }}%" title="{{ $currency }} {{ number_format($month['volume'], 2) }}"></span>
                                            </div>
                                            <strong>{{ $month['volume'] > 0 ? number_format($month['volume'], 0) : '—' }}</strong>
                                            <small>{{ $month['label'] }}</small>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @empty
                            <p class="escrow-empty">No transaction volume recorded yet.</p>
                        @endforelse
                    </article>

                    <article class="escrow-card">
                        <div class="escrow-card-heading">
                            <div>
                                <h2>Lifecycle distribution</h2>
                                <p>Current transaction count by status</p>
                            </div>
                        </div>
                        @php
                            $statusTotal = (int) $statusCounts->sum('total');
                        @endphp
                        @forelse($statusCounts as $statusCount)
                            @php
                                $statusWidth = $statusTotal > 0 ? round($statusCount->total / $statusTotal * 100, 1) : 0;
                                $statusValue = $statusCount->status->value;
                            @endphp
                            <div class="escrow-status-distribution">
                                <div class="escrow-distribution-label">
                                    <span class="escrow-status escrow-status-{{ strtolower($statusValue) }}">{{ ucwords(strtolower(str_replace('_', ' ', $statusValue))) }}</span>
                                    <strong>{{ number_format($statusCount->total) }}</strong>
                                </div>
                                <div class="escrow-distribution-track" role="img" aria-label="{{ $statusWidth }} percent">
                                    <span style="width: {{ $statusWidth }}%"></span>
                                </div>
                            </div>
                        @empty
                            <p class="escrow-empty">No transactions recorded yet.</p>
                        @endforelse
                    </article>

                    <article class="escrow-card escrow-financial-card">
                        <div class="escrow-card-heading">
                            <div>
                                <h2>Held and released</h2>
                                <p>Reconciled by transaction currency</p>
                            </div>
                        </div>
                        @forelse($currencyMetrics as $currency)
                            @php
                                $held = (float) $currency->secured_funds;
                                $released = (float) $currency->released_funds;
                                $maximum = max($held, $released, 1);
                            @endphp
                            <div class="escrow-currency-performance">
                                <h3>{{ $currency->currency }}</h3>
                                <div class="escrow-fund-comparison">
                                    <div>
                                        <span>Held</span>
                                        <strong>{{ $currency->currency }} {{ number_format($held, 2) }}</strong>
                                        <div class="escrow-distribution-track escrow-track-held"><span style="width: {{ round($held / $maximum * 100, 1) }}%"></span></div>
                                    </div>
                                    <div>
                                        <span>Released</span>
                                        <strong>{{ $currency->currency }} {{ number_format($released, 2) }}</strong>
                                        <div class="escrow-distribution-track escrow-track-released"><span style="width: {{ round($released / $maximum * 100, 1) }}%"></span></div>
                                    </div>
                                </div>
                                <p>Volume {{ $currency->currency }} {{ number_format((float) $currency->transaction_volume, 2) }} <span>·</span> Fees {{ $currency->currency }} {{ number_format((float) $currency->platform_fees, 2) }}</p>
                            </div>
                        @empty
                            <p class="escrow-empty">No currency activity recorded yet.</p>
                        @endforelse
                    </article>

                    <article class="escrow-card">
                        <div class="escrow-card-heading">
                            <div>
                                <h2>Operations queue</h2>
                                <p>Items that may need staff review</p>
                            </div>
                        </div>
                        <a class="escrow-queue-link" href="{{ route('admin.escrow.disputes') }}">
                            <span><strong>Open disputes</strong><small>Evidence and resolution decisions</small></span>
                            <strong>{{ number_format($openDisputes) }}</strong>
                        </a>
                        <a class="escrow-queue-link" href="{{ route('admin.escrow.risk') }}">
                            <span><strong>Risk reviews</strong><small>Pending compliance clearance</small></span>
                            <strong>{{ number_format($riskReviews) }}</strong>
                        </a>
                        <a class="escrow-queue-link" href="{{ route('admin.escrow.transactions', ['status' => 'PAYMENT_PROCESSING']) }}">
                            <span><strong>Payments processing</strong><small>Awaiting provider or staff confirmation</small></span>
                            <strong>{{ number_format($metrics['pending_funding']) }}</strong>
                        </a>
                    </article>
                </section>

                <section class="escrow-card escrow-list-card" aria-labelledby="recent-transactions-heading">
                    <div class="escrow-card-heading">
                        <div>
                            <h2 id="recent-transactions-heading">Recent transactions</h2>
                            <p>Latest activity across the escrow platform</p>
                        </div>
                        <a class="escrow-text-link" href="{{ route('admin.escrow.transactions') }}">Open transaction register</a>
                    </div>
                    <div class="escrow-table-wrap">
                        <table class="escrow-table escrow-responsive-table">
                            <thead><tr><th>Reference</th><th>Transaction</th><th>Customer</th><th>Amount</th><th>Status</th><th>Risk</th></tr></thead>
                            <tbody>
                                @forelse($recentTransactions as $transaction)
                                    <tr>
                                        <td data-label="Reference"><a class="escrow-reference-link" href="{{ route('escrow.show', $transaction) }}">{{ $transaction->reference }}</a><small>{{ $transaction->title }}</small><small>{{ $transaction->created_at->format('d M Y') }}</small></td>
                                        <td data-label="Transaction"><strong>{{ $transaction->title }}</strong><small>{{ ucfirst(strtolower($transaction->industry)) }} · {{ $transaction->transaction_type }}</small></td>
                                        <td data-label="Customer">{{ $transaction->creator->name }}</td>
                                        <td data-label="Amount"><strong class="escrow-amount">{{ $transaction->currency }} {{ number_format((float) $transaction->amount, 2) }}</strong><small>Fee {{ $transaction->currency }} {{ number_format((float) $transaction->fee_amount, 2) }}</small></td>
                                        <td data-label="Status"><span class="escrow-status escrow-status-{{ strtolower($transaction->status->value) }}">{{ $transaction->status->label() }}</span></td>
                                        <td data-label="Risk"><span class="escrow-risk escrow-risk-{{ strtolower($transaction->risk_level) }}">{{ ucfirst(strtolower($transaction->risk_level)) }}</span></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="escrow-empty">No transactions have been created yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            </main>
        </div>
    </div>
@endsection
