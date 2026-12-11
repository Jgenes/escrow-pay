@extends('auth.dashboard-layout')

@section('title', 'Escrow API documentation | Airlipa')

@section('content')
    <div class="account-shell">
        @include('auth.partials.account-sidebar', ['user' => $user ?? auth()->user(), 'activeItem' => 'api-keys'])

        <div class="account-workspace">
            @include('auth.partials.account-topbar', ['user' => $user ?? auth()->user(), 'pageTitle' => 'API docs'])

            <main class="account-main">
                <div class="account-heading">
                    <div>
                        <p>REST API &middot; OpenAPI 3.1</p>
                        <h1>Escrow API documentation</h1>
                    </div>
                    <a class="account-chat-button" href="{{ route('api.openapi') }}">
                        <svg viewBox="0 0 24 24" fill="none"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/></svg>
                        Download openapi.yaml
                    </a>
                </div>

                <section class="escrow-tab-panel active">
                    <h2>Authentication</h2>
                    <p>Authenticate with a bearer token created in <a href="{{ route('api-tokens.index') }}">API Keys</a>:</p>
                    <pre class="escrow-json">curl -H "Authorization: Bearer alp_your_token_here" \
     {{ url('/api/escrow/transactions') }}</pre>

                    <h2>Endpoints</h2>
                    <table class="escrow-table">
                        <thead><tr><th>Method</th><th>Path</th><th>Description</th></tr></thead>
                        <tbody>
                            <tr><td>GET</td><td><code>/api/escrow/transactions</code></td><td>List your transactions (staff see all).</td></tr>
                            <tr><td>POST</td><td><code>/api/escrow/transactions</code></td><td>Create a transaction and invite the counterparty.</td></tr>
                            <tr><td>GET</td><td><code>/api/escrow/transactions/{id}</code></td><td>Transaction details.</td></tr>
                            <tr><td>POST</td><td><code>/api/escrow/transactions/{id}/accept</code></td><td>Accept the invitation.</td></tr>
                            <tr><td>POST</td><td><code>/api/escrow/transactions/{id}/fund</code></td><td>Initiate a provider payment.</td></tr>
                            <tr><td>POST</td><td><code>/api/escrow/transactions/{id}/milestones</code></td><td>Add a milestone.</td></tr>
                            <tr><td>POST</td><td><code>/api/escrow/transactions/{id}/milestones/{m}/submit</code></td><td>Submit milestone work.</td></tr>
                            <tr><td>POST</td><td><code>/api/escrow/transactions/{id}/milestones/{m}/approve</code></td><td>Approve milestone work.</td></tr>
                            <tr><td>POST</td><td><code>/api/escrow/transactions/{id}/release</code></td><td>Release escrowed funds.</td></tr>
                            <tr><td>POST</td><td><code>/api/escrow/transactions/{id}/disputes</code></td><td>Open a dispute.</td></tr>
                            <tr><td>POST</td><td><code>/api/escrow/transactions/{id}/refunds</code></td><td>Refund escrowed funds.</td></tr>
                            <tr><td>GET</td><td><code>/api/escrow/transactions/{id}/timeline</code></td><td>Full event timeline.</td></tr>
                            <tr><td>GET</td><td><code>/api/escrow/transactions/{id}/ledger</code></td><td>Double-entry ledger activity.</td></tr>
                        </tbody>
                    </table>

                    <h2>Webhooks</h2>
                    <p>Payment providers post signed callbacks to <code>/api/webhooks/payments/{provider}</code>. Signatures are verified server-side; duplicate events are idempotent.</p>

                    <p>Full machine-readable contract: <a href="{{ route('api.openapi') }}">openapi.yaml</a> (OpenAPI 3.1).</p>
                </section>
            </main>
        </div>
    </div>
@endsection
