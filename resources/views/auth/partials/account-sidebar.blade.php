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
        <a class="{{ $activeItem === 'dashboard' ? 'account-nav-active' : '' }}" href="{{ route('dashboard') }}">
            <svg viewBox="0 0 24 24" fill="none"><rect x="4" y="4" width="6" height="6" rx="1"/><rect x="14" y="4" width="6" height="6" rx="1"/><rect x="4" y="14" width="6" height="6" rx="1"/><rect x="14" y="14" width="6" height="6" rx="1"/></svg>
            Dashboard
        </a>
        <a class="{{ $activeItem === 'deposit' ? 'account-nav-active' : '' }}" href="{{ route('deposit.create') }}">
            <svg viewBox="0 0 24 24" fill="none"><path d="M12 3v18M8 7l4-4 4 4"/><rect x="4" y="14" width="16" height="7" rx="2"/></svg>
            Deposit
        </a>
        <a class="{{ $activeItem === 'send' ? 'account-nav-active' : '' }}" href="{{ route('send.create') }}"><svg viewBox="0 0 24 24" fill="none"><path d="M12 21V3M16 17l-4 4-4-4"/><rect x="4" y="3" width="16" height="7" rx="2"/></svg>Send</a>
        <a class="{{ $activeItem === 'escrow' ? 'account-nav-active' : '' }}" href="{{ route('escrow.index') }}"><svg viewBox="0 0 24 24" fill="none"><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/><path d="m9 12 2 2 4-4"/></svg>Escrow</a>
        <a class="{{ $activeItem === 'control-numbers' ? 'account-nav-active' : '' }}" href="{{ route('control-numbers.show') }}"><svg viewBox="0 0 24 24" fill="none"><path d="M12 3v18M3 12h18"/><circle cx="12" cy="12" r="9"/></svg>Control numbers</a>
        <a href="#"><svg viewBox="0 0 24 24" fill="none"><path d="M3 9h18v11H3zM3 9l3-5h12l3 5M8 13v3M16 13v3"/></svg>Airlipa Store</a>
        <a href="#"><svg viewBox="0 0 24 24" fill="none"><path d="M4 12h16M6 7h12M6 17h12"/><circle cx="7" cy="12" r="2"/><circle cx="17" cy="12" r="2"/></svg>History</a>
        <a class="{{ $activeItem === 'api-keys' ? 'account-nav-active' : '' }}" href="{{ route('api-tokens.index') }}"><svg viewBox="0 0 24 24" fill="none"><path d="M8 8V5a4 4 0 0 1 8 0v3M5 8h14l1 13H4L5 8z"/></svg>API Keys</a>
        @if(auth()->user()?->hasEscrowAbility('escrow.transactions.viewAny'))
            <a class="{{ $activeItem === 'admin' ? 'account-nav-active' : '' }}" href="{{ route('admin.escrow.index') }}"><svg viewBox="0 0 24 24" fill="none"><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/><path d="M12 8v4M12 16h.01"/></svg>Escrow admin</a>
        @endif
        <a href="#"><svg viewBox="0 0 24 24" fill="none"><path d="M19 12a7 7 0 0 0-.1-1l-2-1.5-2-3.5-2.4 1A7 7 0 0 0 14.7 5L14.4 2h-4.8L9.3 5a7 7 0 0 0-1.9 1L5 5 3 8.5 5 10a7 7 0 0 0 0 4l-2 1.5L3 19l2.4-1a7 7 0 0 0 1.9 1l.3 3h4.8l.3-3a7 7 0 0 0 1.9-1l2.4 1 2-3.5-2-1.5a7 7 0 0 0 .1-2z"/></svg>Settings</a>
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
