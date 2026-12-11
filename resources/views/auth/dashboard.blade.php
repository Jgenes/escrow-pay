@extends('auth.dashboard-layout')

@section('title', 'Airlipa dashboard')

@section('content')
    <div class="account-shell">
        <aside class="account-sidebar" id="account-sidebar">
            <a class="account-brand" href="{{ route('dashboard') }}" aria-label="Airlipa dashboard">
                <span class="account-brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none">
                        <path d="M5 17.5 11.1 5.8a1 1 0 0 1 1.8 0L19 17.5M8.2 12.5h7.6" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
                <span><strong>Airlipa</strong><small>Marketplace</small></span>
            </a>

            <nav class="account-nav" aria-label="Account navigation">
                <a class="account-nav-active" href="{{ route('dashboard') }}">
                    <svg viewBox="0 0 24 24" fill="none"><rect x="4" y="4" width="6" height="6" rx="1"/><rect x="14" y="4" width="6" height="6" rx="1"/><rect x="4" y="14" width="6" height="6" rx="1"/><rect x="14" y="14" width="6" height="6" rx="1"/></svg>
                    Dashboard
                </a>
                <a href="{{ route('deposit.create') }}"><svg viewBox="0 0 24 24" fill="none"><path d="M12 3v18M8 7l4-4 4 4"/><rect x="4" y="14" width="16" height="7" rx="2"/></svg>Deposit</a>
                <a href="{{ route('send.create') }}"><svg viewBox="0 0 24 24" fill="none"><path d="M12 21V3M16 17l-4 4-4-4"/><rect x="4" y="3" width="16" height="7" rx="2"/></svg>Send</a>
                <a href="{{ route('escrow.index') }}"><svg viewBox="0 0 24 24" fill="none"><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/><path d="m9 12 2 2 4-4"/></svg>Escrow</a>
                <a href="{{ route('control-numbers.show') }}"><svg viewBox="0 0 24 24" fill="none"><path d="M12 3v18M3 12h18"/><circle cx="12" cy="12" r="9"/></svg>Control numbers</a>
                <a href="#"><svg viewBox="0 0 24 24" fill="none"><path d="M3 9h18v11H3zM3 9l3-5h12l3 5M8 13v3M16 13v3"/></svg>Airlipa Store</a>
                <a href="#"><svg viewBox="0 0 24 24" fill="none"><path d="M4 12h16M6 7h12M6 17h12"/><circle cx="7" cy="12" r="2"/><circle cx="17" cy="12" r="2"/></svg>History</a>
                <a href="{{ route('api-tokens.index') }}"><svg viewBox="0 0 24 24" fill="none"><path d="M8 8V5a4 4 0 0 1 8 0v3M5 8h14l1 13H4L5 8z"/></svg>API Keys</a>
                @if($user->hasEscrowAbility('escrow.transactions.viewAny'))
                    <a href="{{ route('admin.escrow.index') }}"><svg viewBox="0 0 24 24" fill="none"><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/><path d="M12 8v4M12 16h.01"/></svg>Escrow admin</a>
                @endif
                <a href="#"><svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="3"/><path d="M19 12a7 7 0 0 0-.1-1l2-1.5-2-3.5-2.4 1A7 7 0 0 0 14.7 5L14.4 2h-4.8L9.3 5a7 7 0 0 0-1.9 1L5 5 3 8.5 5 10a7 7 0 0 0 0 4l-2 1.5L3 19l2.4-1a7 7 0 0 0 1.9 1l.3 3h4.8l.3-3a7 7 0 0 0 1.9-1l2.4 1 2-3.5-2-1.5a7 7 0 0 0 .1-2z"/></svg>Settings</a>
                <a href="#"><svg viewBox="0 0 24 24" fill="none"><path d="M3 21V9l9-6 9 6v12M7 21v-7h10v7"/></svg>Business KYC</a>
                <a href="#"><svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9"/><path d="M12 16v-4M12 8h.01"/></svg>Support</a>
                <a href="#"><svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 0 1 5 0c0 2-2.5 2-2.5 4M12 17h.01"/></svg>About us</a>
            </nav>

            <div class="account-sidebar-bottom">
                <p>Payments made clearer.</p>
                <span>Secure service payments with Airlipa.</span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit">
                        <svg viewBox="0 0 24 24" fill="none"><path d="M10 5H5v14h5M14 8l4 4-4 4M18 12H9"/></svg>
                        Log out
                    </button>
                </form>
            </div>
        </aside>

        <div class="account-workspace">
            <header class="account-topbar">
                <button class="account-menu-button" type="button" aria-label="Open navigation" aria-controls="account-sidebar" aria-expanded="false">
                    <svg viewBox="0 0 24 24" fill="none"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                </button>
                <div class="account-topbar-title">
                    <span class="account-topbar-eyebrow">Airlipa wallet</span>
                    <strong>Dashboard</strong>
                </div>
                <div class="account-topbar-actions">
                    <button class="account-icon-button" type="button" aria-label="Notifications">
                        <svg viewBox="0 0 24 24" fill="none"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
                        <span class="account-notification-dot"></span>
                    </button>
                    <details class="account-profile-menu">
                        <summary class="account-profile" aria-label="Open profile menu">
                            <span>{{ strtoupper(substr($user->name, 0, 1)) }}</span>
                            <span class="account-profile-copy"><strong>{{ $user->name }}</strong><small>Personal account</small></span>
                            <svg viewBox="0 0 24 24" fill="none"><path d="m8 10 4 4 4-4"/></svg>
                        </summary>
                        <div class="account-profile-dropdown">
                            <strong>{{ $user->name }}</strong>
                            <span>{{ $user->email }}</span>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit">Log out</button>
                            </form>
                        </div>
                    </details>
                </div>
            </header>

            <main class="account-main">
                <div class="account-heading">
                    <div>
                        <p>Good {{ now()->hour < 12 ? 'morning' : (now()->hour < 18 ? 'afternoon' : 'evening') }}, {{ strtok($user->name, ' ') }}</p>
                        <h1>Payments overview</h1>
                    </div>
                    <a class="account-chat-button" href="#">
                        <svg viewBox="0 0 24 24" fill="none"><path d="M21 15a4 4 0 0 1-4 4H8l-5 3V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4v8z"/></svg>
                        Chat
                    </a>
                </div>

                <section class="account-stat-grid" aria-label="Wallet overview">
                    <article class="account-stat-card">
                        <span class="account-stat-icon"><svg viewBox="0 0 24 24" fill="none"><rect x="3" y="6" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h3"/></svg></span>
                        <span class="account-stat-menu" aria-hidden="true">···</span>
                        <span class="account-stat-label">Available balance</span>
                        <strong>TZS ••••••</strong>
                        <small>Personal wallet</small>
                    </article>
                    <article class="account-stat-card">
                        <span class="account-stat-icon"><svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9"/><path d="M15 8.5c-.6-.6-1.5-1-2.7-1-1.5 0-2.6.7-2.6 1.9 0 2.8 5.8 1.1 5.8 4 0 1.3-1.2 2.2-2.9 2.2-1.2 0-2.3-.4-3-1.1M12 5.5v13"/></svg></span>
                        <span class="account-stat-menu" aria-hidden="true">···</span>
                        <span class="account-stat-label">Wallet currency</span>
                        <strong>TZS</strong>
                        <small>Tanzanian shilling</small>
                    </article>
                    <article class="account-stat-card">
                        <span class="account-stat-icon"><svg viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h4"/></svg></span>
                        <span class="account-stat-menu" aria-hidden="true">···</span>
                        <span class="account-stat-label">Account number</span>
                        <span class="account-stat-value-row">
                            <strong class="account-stat-number">1218 9558 4994</strong>
                            <button type="button" aria-label="Copy account number" data-copy="121895584994">
                                <svg viewBox="0 0 24 24" fill="none"><rect x="8" y="8" width="11" height="11" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/></svg>
                            </button>
                        </span>
                        <small>Personal account</small>
                    </article>
                    <article class="account-stat-card">
                        <span class="account-stat-icon"><svg viewBox="0 0 24 24" fill="none"><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/><path d="m9 12 2 2 4-4"/></svg></span>
                        <span class="account-stat-menu" aria-hidden="true">···</span>
                        <span class="account-stat-label">Escrow activity</span>
                        @if ($escrowActiveCount > 0)
                            @php
                                $heldText = $escrowHeldByCurrency
                                    ->filter(fn ($amount) => (float) $amount > 0)
                                    ->map(fn ($amount, $currency) => $currency.' '.number_format((float) $amount, 0, '.', ','))
                                    ->implode(' · ');
                            @endphp
                            <strong>{{ $escrowActiveCount }} active</strong>
                            <small>{{ $heldText !== '' ? $heldText.' held · ' : '' }}<a href="{{ route('escrow.index') }}">Open escrow workspace</a></small>
                        @else
                            <strong>No active agreements</strong>
                            <small><a href="{{ route('escrow.create') }}">Start an escrow</a> to protect a payment</small>
                        @endif
                    </article>
                </section>

                <div class="account-dashboard-grid">
                    <section class="account-activity-card" aria-labelledby="account-activity-title">
                        <div class="account-panel-heading">
                            <div>
                                <p>Wallet overview</p>
                                <h2 id="account-activity-title">Money flow</h2>
                            </div>
                            <span class="account-chart-period">Last 7 days</span>
                        </div>
                        <div class="account-activity-chart" role="img" aria-label="Money flow chart. No transactions yet.">
                            <div class="account-chart-axis" aria-hidden="true">
                                <span>TZS</span><span></span><span></span><span></span>
                            </div>
                            <div class="account-chart-plot">
                                <svg viewBox="0 0 800 190" preserveAspectRatio="none" aria-hidden="true">
                                    <path class="account-chart-gridline" d="M0 20H800M0 70H800M0 120H800M0 170H800"/>
                                    <path class="account-chart-baseline" d="M0 170H800"/>
                                </svg>
                                <div class="account-chart-empty">
                                    <span class="account-chart-empty-icon">
                                        <svg viewBox="0 0 24 24" fill="none"><path d="M4 19V5M4 19h17M8 15l4-4 3 3 5-7"/><path d="M17 7h3v3"/></svg>
                                    </span>
                                    <strong>No transactions yet</strong>
                                    <span>Your money flow will appear here when you make a transaction.</span>
                                </div>
                            </div>
                            <div class="account-chart-days" aria-hidden="true">
                                <span>Mon</span><span>Tue</span><span>Wed</span><span>Thu</span><span>Fri</span><span>Sat</span><span>Sun</span>
                            </div>
                        </div>
                    </section>

                    <section class="account-wallet-panel" aria-label="Airlipa wallet card">
                        <div class="account-wallet-card">
                            <div class="account-wallet-card-top">
                                <span class="account-wallet-card-chip" aria-hidden="true"></span>
                                <span>Airlipa</span>
                            </div>
                            <div class="account-wallet-card-number">•••• &nbsp; •••• &nbsp; •••• &nbsp; 4994</div>
                            <div class="account-wallet-card-bottom"><span>{{ $user->name }}</span><span>TZS</span></div>
                        </div>
                        <div class="account-wallet-details">
                            <div class="account-wallet-balance">
                                <span>Available balance</span>
                                <strong>TZS ••••••</strong>
                            </div>
                            <div class="account-wallet-meta">
                                <div><span>Currency</span><strong>TZS</strong></div>
                                <div><span>Account</span><strong>Personal</strong></div>
                                <div><span>Status</span><strong><i></i> Active</strong></div>
                            </div>
                        </div>
                        <div class="account-wallet-actions">
                            <a href="{{ route('send.create') }}"><svg viewBox="0 0 24 24" fill="none"><path d="M21 3 10 14M21 3l-7 18-4-7-7-4 18-7z"/></svg>Send</a>
                            <a href="#"><svg viewBox="0 0 24 24" fill="none"><path d="M12 3v18M8 7l4-4 4 4"/></svg>Deposit</a>
                            <button type="button"><svg viewBox="0 0 24 24" fill="none"><path d="M7 7h11l-3-3M17 17H6l3 3M18 7l-3 3M6 17l3-3"/></svg>Convert</button>
                        </div>
                    </section>
                </div>

                <div class="account-bottom-grid">
                    <section class="account-transactions-panel">
                        <div class="account-panel-heading">
                            <div>
                                <p>Recent activity</p>
                                <h2>Transactions</h2>
                            </div>
                            <a href="#">View all <span aria-hidden="true">›</span></a>
                        </div>
                        <div class="account-empty-transactions">
                            <span class="account-empty-transactions-icon"><svg viewBox="0 0 24 24" fill="none"><path d="M4 6h16M4 12h16M4 18h10"/><circle cx="18" cy="18" r="3"/></svg></span>
                            <strong>No transactions yet</strong>
                            <span>Your completed payments will show up here.</span>
                        </div>
                    </section>
                    <section class="account-quick-panel" aria-label="Quick access">
                        <div class="account-panel-heading">
                            <div><p>Explore Airlipa</p><h2>Quick access</h2></div>
                        </div>
                        <div class="account-quick-links">
                            <a class="account-tool-card" href="#">
                                <span class="account-tool-icon"><svg viewBox="0 0 24 24" fill="none"><path d="M3 9h18v11H3zM3 9l3-5h12l3 5M8 13v3M16 13v3"/></svg></span>
                                <span><strong>Shop services</strong><small>Find and pay trusted providers</small></span>
                                <svg class="account-tool-arrow" viewBox="0 0 24 24" fill="none"><path d="m9 18 6-6-6-6"/></svg>
                            </a>
                            <a class="account-tool-card" href="{{ route('escrow.index') }}">
                                <span class="account-tool-icon"><svg viewBox="0 0 24 24" fill="none"><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/><path d="m9 12 2 2 4-4"/></svg></span>
                                <span><strong>Escrow</strong><small>Protect payments with escrow deals</small></span>
                                <svg class="account-tool-arrow" viewBox="0 0 24 24" fill="none"><path d="m9 18 6-6-6-6"/></svg>
                            </a>
                            <a class="account-tool-card" href="{{ route('api-tokens.index') }}">
                                <span class="account-tool-icon"><svg viewBox="0 0 24 24" fill="none"><path d="M8 8V5a4 4 0 0 1 8 0v3M5 8h14l1 13H4L5 8z"/><circle cx="12" cy="14" r="2"/></svg></span>
                                <span><strong>API keys</strong><small>Developer access and webhooks</small></span>
                                <svg class="account-tool-arrow" viewBox="0 0 24 24" fill="none"><path d="m9 18 6-6-6-6"/></svg>
                            </a>
                        </div>
                    </section>
                </div>
            </main>
        </div>
    </div>
    <div class="account-sidebar-overlay" aria-hidden="true"></div>
    <script>
        const menuButton = document.querySelector('.account-menu-button');
        const sidebar = document.querySelector('.account-sidebar');
        const overlay = document.querySelector('.account-sidebar-overlay');

        const closeMenu = () => {
            sidebar?.classList.remove('is-open');
            overlay?.classList.remove('is-open');
            menuButton?.setAttribute('aria-expanded', 'false');
        };

        menuButton?.addEventListener('click', () => {
            const isOpen = sidebar?.classList.toggle('is-open');
            overlay?.classList.toggle('is-open', isOpen);
            menuButton.setAttribute('aria-expanded', String(isOpen));
        });
        overlay?.addEventListener('click', closeMenu);

        document.querySelectorAll('[data-copy]').forEach((button) => {
            button.addEventListener('click', async () => {
                await navigator.clipboard?.writeText(button.dataset.copy);
                button.classList.add('is-copied');
                window.setTimeout(() => button.classList.remove('is-copied'), 1200);
            });
        });
    </script>
@endsection
