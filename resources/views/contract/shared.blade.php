<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <title>{{ $transaction->reference }} — Contract summary | Airlipa escrow</title>
        @vite(['resources/css/app.css'])
    </head>
    <body class="auth-page">
        <main class="contract-share-page">
            <header class="contract-share-header">
                <a class="auth-brand" href="{{ route('home') }}">
                    <span class="auth-brand-mark" aria-hidden="true">A</span>
                    <span>Airlipa</span>
                </a>
                <span class="contract-share-badge">Read-only contract view</span>
            </header>

            <section class="contract-share-card">
                <p><code>{{ $transaction->reference }}</code> &middot; {{ ucfirst(strtolower($transaction->industry)) }} &middot; {{ $transaction->transaction_type }}</p>
                <h1>{{ $transaction->title }}</h1>
                <p>
                    <span class="escrow-status escrow-status-{{ strtolower($transaction->status->value) }}">{{ $transaction->status->label() }}</span>
                </p>

                <div class="contract-share-amount">
                    <span>Agreed amount</span>
                    <strong>{{ $transaction->currency }} {{ number_format((float) $transaction->amount, 2) }}</strong>
                </div>

                <dl class="escrow-review-list">
                    <div><dt>Release condition</dt><dd>{{ ucwords(strtolower(str_replace('_', ' ', $transaction->release_condition))) }}</dd></div>
                    <div><dt>Description</dt><dd>{{ $transaction->description ?: '—' }}</dd></div>
                    <div><dt>Terms</dt><dd>{{ $transaction->terms['body'] ?? '—' }}</dd></div>
                    <div><dt>Funding deadline</dt><dd>{{ $transaction->funding_deadline_at?->format('d M Y H:i') ?? '—' }}</dd></div>
                    <div><dt>Delivery deadline</dt><dd>{{ $transaction->delivery_deadline_at?->format('d M Y H:i') ?? '—' }}</dd></div>
                    <div><dt>Created by</dt><dd>{{ $transaction->creator->name }} on {{ $transaction->created_at->format('d M Y') }}</dd></div>
                </dl>

                <h2>Parties</h2>
                <table class="escrow-table">
                    <thead><tr><th>Party</th><th>Role</th><th>Status</th><th>Contact</th></tr></thead>
                    <tbody>
                        @foreach($parties as $party)
                            <tr>
                                <td>{{ $party['name'] }}</td>
                                <td>{{ $party['role'] }}</td>
                                <td>{{ $party['status'] }}</td>
                                <td>{{ $party['email'] ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                @if($transaction->milestones->isNotEmpty())
                    <h2>Milestones</h2>
                    <table class="escrow-table">
                        <thead><tr><th>#</th><th>Milestone</th><th>Amount</th><th>Description</th></tr></thead>
                        <tbody>
                            @foreach($transaction->milestones as $milestone)
                                <tr>
                                    <td>{{ $milestone->sequence }}</td>
                                    <td>{{ $milestone->name }}</td>
                                    <td>{{ $transaction->currency }} {{ number_format((float) $milestone->amount, 2) }}</td>
                                    <td>{{ $milestone->description ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif

                <p class="contract-share-footnote">
                    This page is a read-only summary shared from Airlipa Escrow on
                    {{ $share->created_at->format('d M Y') }}. To take action on this contract,
                    <a href="{{ route('login') }}">sign in</a> with an account that is a party to it.
                    The sharing parties can revoke this link at any time.
                </p>
            </section>
        </main>
    </body>
</html>
