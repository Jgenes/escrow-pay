<header class="account-topbar">
    <button class="account-menu-button" type="button" aria-label="Open navigation" aria-controls="account-sidebar" aria-expanded="false">
        <svg viewBox="0 0 24 24" fill="none"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
    </button>
    <div class="account-topbar-title">
        <span class="account-topbar-eyebrow">Airlipa wallet</span>
        <strong>{{ $pageTitle }}</strong>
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
