@extends('auth.dashboard-layout')

@section('title', 'Disputes | Airlipa escrow operations')

@section('content')
    <div class="account-shell">
        @include('auth.partials.account-sidebar', ['user' => $user ?? auth()->user(), 'activeItem' => 'admin'])

        <div class="account-workspace">
            @include('auth.partials.account-topbar', ['user' => $user ?? auth()->user(), 'pageTitle' => 'Disputes'])

            <main class="account-main escrow-main">
                <header class="escrow-page-header">
                    <div>
                        <p class="escrow-eyebrow">Risk operations</p>
                        <h1>Dispute cases</h1>
                        <p class="escrow-page-subtitle">Review evidence, follow the case history and record a resolution against the related transaction.</p>
                    </div>
                </header>

                @if(session('status'))
                    <div class="escrow-alert escrow-alert-success" role="status">{{ session('status') }}</div>
                @endif
                @if($errors->any())
                    <div class="escrow-alert escrow-alert-error" role="alert">
                        <strong>Please review the form.</strong>
                        <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endif

                @include('admin.escrow.partials.navigation', ['active' => 'disputes'])

                <section class="escrow-card escrow-filter-card" aria-labelledby="dispute-filter-heading">
                    <div class="escrow-card-heading">
                        <div>
                            <h2 id="dispute-filter-heading">Case register</h2>
                            <p>Search by reference, participant, reason or case description.</p>
                        </div>
                        @if(count($filters) > 0)
                            <a class="escrow-text-link" href="{{ route('admin.escrow.disputes') }}">Clear filters</a>
                        @endif
                    </div>
                    <form method="GET" action="{{ route('admin.escrow.disputes') }}" class="escrow-filters escrow-dispute-filters">
                        <label class="escrow-filter-search">
                            <span>Search cases</span>
                            <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Reference, party, reason or description">
                        </label>
                        <label>
                            <span>Case status</span>
                            <select name="status">
                                <option value="">All statuses</option>
                                @foreach($statuses as $status)
                                    <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ ucwords(strtolower(str_replace('_', ' ', $status->value))) }}</option>
                                @endforeach
                            </select>
                        </label>
                        <div class="escrow-filter-actions"><button type="submit" class="escrow-btn escrow-btn-primary">Apply filters</button></div>
                    </form>
                </section>

                <section class="escrow-card escrow-list-card" aria-labelledby="dispute-list-heading">
                    <div class="escrow-card-heading">
                        <div>
                            <h2 id="dispute-list-heading">Dispute queue</h2>
                            <p>{{ $disputes->total() }} {{ \Illuminate\Support\Str::plural('case', $disputes->total()) }} found</p>
                        </div>
                        @if($disputes->total() > 0)
                            <span class="escrow-list-range">{{ $disputes->firstItem() }}–{{ $disputes->lastItem() }} of {{ $disputes->total() }}</span>
                        @endif
                    </div>
                    <div class="escrow-table-wrap">
                        <table class="escrow-table escrow-responsive-table">
                            <thead><tr><th>Case</th><th>Transaction</th><th>Parties</th><th>Opened by</th><th>Assigned officer</th><th>Evidence</th><th>Status</th><th>Review</th></tr></thead>
                            <tbody>
                                @forelse($disputes as $dispute)
                                    @php
                                        $payer = $dispute->transaction->parties->first(fn ($party) => in_array($party->role->value, ['BUYER', 'CLIENT'], true));
                                        $payee = $dispute->transaction->parties->first(fn ($party) => in_array($party->role->value, ['SELLER', 'PROVIDER', 'CONTRACTOR'], true));
                                    @endphp
                                    <tr>
                                        <td data-label="Case"><strong>#{{ $dispute->id }}</strong><small>{{ $dispute->created_at->format('d M Y, H:i') }}</small></td>
                                        <td data-label="Transaction"><a class="escrow-reference-link" href="{{ route('escrow.show', $dispute->transaction) }}?tab=dispute">{{ $dispute->transaction->reference }}</a><small>{{ $dispute->transaction->title }}</small></td>
                                        <td data-label="Parties"><strong>{{ $payer?->user?->name ?? $payer?->invitation_email ?? 'Payer not assigned' }}</strong><small>{{ $payee?->user?->name ?? $payee?->invitation_email ?? 'Payee not assigned' }}</small></td>
                                        <td data-label="Opened by">{{ $dispute->opener->name }}</td>
                                        <td data-label="Assigned officer">{{ $dispute->assignee?->name ?? 'Unassigned' }}</td>
                                        <td data-label="Evidence">{{ number_format($dispute->evidence->count()) }} {{ \Illuminate\Support\Str::plural('file', $dispute->evidence->count()) }}</td>
                                        <td data-label="Status"><span class="escrow-status escrow-status-{{ strtolower($dispute->status->value) }}">{{ ucwords(strtolower(str_replace('_', ' ', $dispute->status->value))) }}</span><small>{{ $dispute->response_deadline_at?->isPast() ? 'Response overdue' : ($dispute->response_deadline_at?->format('d M Y H:i') ?? 'No response deadline') }}</small></td>
                                        <td data-label="Review"><a class="escrow-btn escrow-btn-secondary escrow-btn-small" href="{{ route('escrow.show', $dispute->transaction) }}?tab=dispute">Review case</a></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="8" class="escrow-empty"><strong>No dispute cases found.</strong><span>Adjust the filters or return to the operations overview.</span></td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    {{ $disputes->links() }}
                </section>
            </main>
        </div>
    </div>
@endsection
