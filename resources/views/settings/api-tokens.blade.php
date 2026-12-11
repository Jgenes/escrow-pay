@extends('auth.dashboard-layout')

@section('title', 'API keys | Airlipa')

@section('content')
    <div class="account-shell">
        @include('auth.partials.account-sidebar', ['user' => $user ?? auth()->user(), 'activeItem' => 'api-keys'])

        <div class="account-workspace">
            @include('auth.partials.account-topbar', ['user' => $user ?? auth()->user(), 'pageTitle' => 'API Keys'])

            <main class="account-main">
                <div class="account-heading">
                    <div>
                        <p>Developer access</p>
                        <h1>API keys</h1>
                    </div>
                    <a class="account-chat-button" href="{{ route('api.docs') }}">
                        <svg viewBox="0 0 24 24" fill="none"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
                        API documentation
                    </a>
                </div>

                @if(session('status'))
                    <div class="escrow-alert escrow-alert-success">{{ session('status') }}</div>
                @endif

                @if($newToken)
                    <div class="escrow-alert">
                        <strong>Your new API token (shown once):</strong>
                        <code class="escrow-token">{{ $newToken }}</code>
                        <p>Use it as a bearer token on <code>/api/escrow/*</code> requests.</p>
                    </div>
                @endif

                <form method="POST" action="{{ route('api-tokens.store') }}" class="escrow-filters">
                    @csrf
                    <input type="text" name="name" placeholder="Token name (e.g. accounting integration)" required>
                    <input type="number" name="expires_in_days" placeholder="Expires in days (optional)" min="1" max="365">
                    <button type="submit" class="escrow-btn escrow-btn-primary">Create token</button>
                </form>

                <div class="escrow-table-wrap">
                    <table class="escrow-table">
                        <thead><tr><th>Name</th><th>Token</th><th>Created</th><th>Last used</th><th>Expires</th><th></th></tr></thead>
                        <tbody>
                            @forelse($tokens as $token)
                                <tr>
                                    <td>{{ $token->name }}</td>
                                    <td><code>alp_••••{{ $token->last_four }}</code></td>
                                    <td>{{ $token->created_at->format('d M Y') }}</td>
                                    <td>{{ $token->last_used_at?->format('d M Y H:i') ?? 'Never' }}</td>
                                    <td>{{ $token->expires_at?->format('d M Y') ?? 'No expiry' }}</td>
                                    <td>
                                        <form method="POST" action="{{ route('api-tokens.destroy', $token) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="escrow-btn escrow-btn-secondary">Revoke</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="escrow-empty">No API tokens yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </main>
        </div>
    </div>
@endsection
