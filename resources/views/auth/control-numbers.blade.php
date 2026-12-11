@extends('auth.dashboard-layout')

@section('title', 'Control numbers | Airlipa')

@section('content')
    <div class="account-shell">
        @include('auth.partials.account-sidebar', ['activeItem' => 'control-numbers'])

        <div class="account-workspace">
            @include('auth.partials.account-topbar', ['pageTitle' => 'Control numbers'])

            <main class="account-main control-number-main">
                <div class="deposit-page-heading">
                    <div>
                        <a class="deposit-back-link" href="{{ route('dashboard') }}">
                            <svg viewBox="0 0 24 24" fill="none"><path d="m15 18-6-6 6-6"/></svg>
                            Back to dashboard
                        </a>
                        <p>Airlipa payments</p>
                        <h1>Your personal control number</h1>
                        <span>A permanent 12-digit number other Airlipa users can use to pay you.</span>
                    </div>
                    <div class="deposit-heading-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none"><path d="M12 3v18M3 12h18"/><circle cx="12" cy="12" r="9"/></svg>
                    </div>
                </div>

                <div class="send-demo-notice" role="note">
                    <strong>Airlipa demo payments only.</strong>
                    Payments made with this number update the Airlipa demo ledger; no real funds move. This is not a GePG, Selcom, bank, or mobile-money bill control number.
                </div>

                @if (session('control_number_notice'))
                    <div class="deposit-notice" role="status">{{ session('control_number_notice') }}</div>
                @endif

                <div class="control-number-layout">
                    <section class="control-number-card" aria-labelledby="control-number-title">
                        <span class="control-number-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none"><path d="M12 3v18M3 12h18"/><circle cx="12" cy="12" r="9"/></svg>
                        </span>
                        <p>Personal Airlipa number</p>
                        <h2 id="control-number-title">
                            {{ $user->control_number ? 'Ready to receive demo payments' : 'Generate your personal number' }}
                        </h2>

                        @if ($user->control_number)
                            <div class="control-number-display">
                                <strong>{{ $user->control_number }}</strong>
                                <button
                                    class="control-number-copy"
                                    type="button"
                                    data-copy-control-number="{{ $user->control_number }}"
                                >
                                    Copy number
                                </button>
                            </div>
                            <p class="control-number-help">Keep this number and share it with people who need to pay you through Airlipa.</p>
                            <a class="deposit-submit control-number-send-link" href="{{ route('send.create') }}">Go to Send Money</a>
                        @else
                            <p class="control-number-help">Airlipa will assign one unique 12-digit number to your account. It stays the same and cannot be changed.</p>
                            <form method="POST" action="{{ route('control-numbers.store') }}">
                                @csrf
                                <button class="deposit-submit control-number-generate" type="submit">
                                    Generate my personal number
                                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                                </button>
                            </form>
                        @endif
                    </section>

                    <aside class="control-number-info">
                        <section class="deposit-info-card">
                            <span class="deposit-info-icon">
                                <svg viewBox="0 0 24 24" fill="none"><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/><path d="m9 12 2 2 4-4"/></svg>
                            </span>
                            <h2>Receive inside Airlipa</h2>
                            <p>Ask the sender to choose Airlipa in Send Money, enter your 12-digit number, and submit the amount. The demo ledger will credit your sample balance.</p>
                        </section>

                        <section class="control-number-provider-card">
                            <span class="control-number-provider-status">Not connected</span>
                            <h2>External bill payments</h2>
                            <p>Selcom bill payments are not configured. They require a Selcom merchant account and provider credentials. Your personal Airlipa number cannot be used to pay an external bill.</p>
                        </section>
                    </aside>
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
            menuButton?.setAttribute('aria-expanded', String(isOpen));
        });
        overlay?.addEventListener('click', closeMenu);

        const copyButton = document.querySelector('[data-copy-control-number]');
        copyButton?.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(copyButton.dataset.copyControlNumber);
                copyButton.textContent = 'Copied';
            } catch {
                copyButton.textContent = 'Copy unavailable';
            }

            window.setTimeout(() => {
                copyButton.textContent = 'Copy number';
            }, 1500);
        });
    </script>
@endsection
