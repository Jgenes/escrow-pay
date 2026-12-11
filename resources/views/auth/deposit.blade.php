@extends('auth.dashboard-layout')

@section('title', 'Deposit | Airlipa')

@section('content')
    @php
        $bankDepositActive = old('deposit_method') === 'bank' || session('active_deposit_tab') === 'bank';
    @endphp

    <div class="account-shell">
        @include('auth.partials.account-sidebar', ['activeItem' => 'deposit'])

        <div class="account-workspace">
            @include('auth.partials.account-topbar', ['pageTitle' => 'Deposit'])

            <main class="account-main deposit-main">
                <div class="deposit-page-heading">
                    <div>
                        <a class="deposit-back-link" href="{{ route('dashboard') }}">
                            <svg viewBox="0 0 24 24" fill="none"><path d="m15 18-6-6 6-6"/></svg>
                            Back to dashboard
                        </a>
                        <p>Wallet funding</p>
                        <h1>Add money to Airlipa</h1>
                        <span>Choose how you’d like to add money to your wallet.</span>
                    </div>
                    <div class="deposit-heading-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none"><path d="M12 3v18M8 7l4-4 4 4"/><rect x="4" y="14" width="16" height="7" rx="2"/></svg>
                    </div>
                </div>

                @if (session('deposit_notice'))
                    <div class="deposit-notice" role="status">{{ session('deposit_notice') }}</div>
                @endif

                <div class="deposit-content-grid">
                    <section class="deposit-form-card" aria-labelledby="deposit-form-title">
                        <div class="deposit-card-heading">
                            <div>
                                <span>01</span>
                                <div>
                                    <h2 id="deposit-form-title">Deposit details</h2>
                                    <p>Choose your location and enter the amount to add.</p>
                                </div>
                            </div>
                            <span class="deposit-secure-label">
                                <svg viewBox="0 0 24 24" fill="none"><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/><path d="m9 12 2 2 4-4"/></svg>
                                Secure
                            </span>
                        </div>

                        <div class="deposit-tabs" role="tablist" aria-label="Deposit method">
                            <button
                                class="deposit-tab {{ $bankDepositActive ? '' : 'is-active' }}"
                                id="mobile-money-tab"
                                type="button"
                                role="tab"
                                aria-selected="{{ $bankDepositActive ? 'false' : 'true' }}"
                                aria-controls="mobile-money-panel"
                                data-deposit-tab="mobile-money"
                                tabindex="{{ $bankDepositActive ? '-1' : '0' }}"
                            >
                                <svg viewBox="0 0 24 24" fill="none"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 7h6M10 17h4"/></svg>
                                Mobile money
                            </button>
                            <button
                                class="deposit-tab"
                                id="bank-deposit-tab"
                                type="button"
                                role="tab"
                                aria-selected="{{ $bankDepositActive ? 'true' : 'false' }}"
                                aria-controls="bank-deposit-panel"
                                data-deposit-tab="bank"
                                tabindex="{{ $bankDepositActive ? '0' : '-1' }}"
                            >
                                <svg viewBox="0 0 24 24" fill="none"><path d="M3 10h18M5 10V7l7-4 7 4v3M5 20v-7M9 20v-7M15 20v-7M19 20v-7M3 20h18"/></svg>
                                Bank deposit
                            </button>
                        </div>

                        <section
                            class="deposit-tab-panel"
                            id="mobile-money-panel"
                            role="tabpanel"
                            aria-labelledby="mobile-money-tab"
                            data-deposit-panel="mobile-money"
                            @if ($bankDepositActive) hidden @endif
                        >
                        <form class="deposit-form" method="POST" action="{{ route('deposit.store') }}">
                            @csrf
                            <input type="hidden" name="deposit_method" value="mobile-money">

                            <div class="deposit-provider-row deposit-mobile-provider-row">
                                <span>Supported mobile money</span>
                                <div class="deposit-logo-row" role="list" aria-label="Mobile money providers">
                                    <span class="deposit-logo-chip" role="listitem">
                                        <img src="{{ asset('images/deposit-providers/mpesa.png') }}" alt="M-Pesa" loading="lazy" decoding="async">
                                    </span>
                                    <span class="deposit-logo-chip" role="listitem">
                                        <img src="{{ asset('images/deposit-providers/mixx-by-yas.png') }}" alt="Tigo Pesa, now Mixx by Yas" loading="lazy" decoding="async">
                                    </span>
                                    <span class="deposit-logo-chip" role="listitem">
                                        <img src="{{ asset('images/deposit-providers/airtel.svg') }}" alt="Airtel Money" loading="lazy" decoding="async">
                                    </span>
                                    <span class="deposit-logo-chip deposit-logo-chip--dark" role="listitem">
                                        <img src="{{ asset('images/deposit-providers/selcom.png') }}" alt="Selcom" loading="lazy" decoding="async">
                                    </span>
                                </div>
                            </div>

                            <div class="deposit-field">
                                <label for="country">Country</label>
                                <div class="deposit-select-wrap">
                                    <span class="deposit-country-code" aria-hidden="true">TZ</span>
                                    <select id="country" name="country" required>
                                        <option value="TZ" @selected(old('country', 'TZ') === 'TZ')>Tanzania</option>
                                    </select>
                                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m7 10 5 5 5-5"/></svg>
                                </div>
                                <small>Deposits are received in Tanzanian shillings (TZS).</small>
                                @error('country')<span class="deposit-field-error">{{ $message }}</span>@enderror
                            </div>

                            <div class="deposit-field">
                                <label for="amount">Amount to deposit</label>
                                <div class="deposit-input-wrap deposit-amount-wrap">
                                    <span>TZS</span>
                                    <input
                                        id="amount"
                                        name="amount"
                                        type="number"
                                        min="1"
                                        step="any"
                                        inputmode="decimal"
                                        placeholder="Enter amount"
                                        value="{{ old('amount') }}"
                                        required
                                    >
                                </div>
                                <small>Enter the amount you want to add to your wallet.</small>
                                @error('amount')<span class="deposit-field-error">{{ $message }}</span>@enderror
                            </div>

                            <div class="deposit-field">
                                <label for="phone_number">Mobile money number</label>
                                <div class="deposit-input-wrap deposit-phone-wrap">
                                    <span class="deposit-phone-prefix"><strong>TZ</strong> +255</span>
                                    <input
                                        id="phone_number"
                                        name="phone_number"
                                        type="tel"
                                        inputmode="numeric"
                                        autocomplete="tel-national"
                                        pattern="[0-9]{9}"
                                        maxlength="9"
                                        placeholder="712 345 678"
                                        value="{{ old('phone_number') }}"
                                        required
                                    >
                                </div>
                                <small>You’ll receive a mobile-money prompt to approve.</small>
                                @error('phone_number')<span class="deposit-field-error">{{ $message }}</span>@enderror
                            </div>

                            <button class="deposit-submit" type="submit">
                                Continue
                                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                            </button>
                            <p class="deposit-disclaimer">No money will be charged until you approve a prompt from your mobile-money provider.</p>
                        </form>
                        </section>

                        <section
                            class="deposit-bank-panel deposit-tab-panel"
                            id="bank-deposit-panel"
                            role="tabpanel"
                            aria-labelledby="bank-deposit-tab"
                            data-deposit-panel="bank"
                            @unless ($bankDepositActive) hidden @endunless
                        >
                            <form class="deposit-form deposit-bank-form" method="POST" action="{{ route('deposit.bank.store') }}">
                                @csrf
                                <input type="hidden" name="deposit_method" value="bank">
                                <div class="deposit-bank-intro">
                                    <span class="deposit-bank-icon">
                                        <svg viewBox="0 0 24 24" fill="none"><path d="M3 10h18M5 10V7l7-4 7 4v3M5 20v-7M9 20v-7M15 20v-7M19 20v-7M3 20h18"/></svg>
                                    </span>
                                    <div>
                                        <h3>Bank transfer details</h3>
                                        <p>Tell us about the transfer you’ve already made. We’ll verify it before any wallet credit.</p>
                                    </div>
                                </div>

                                <div class="deposit-provider-row deposit-bank-provider-row">
                                    <span>Supported banks and payment providers</span>
                                    <div class="deposit-logo-row" role="list" aria-label="Supported banks and payment providers">
                                        <span class="deposit-logo-chip" role="listitem">
                                            <img src="{{ asset('images/deposit-providers/crdb.svg') }}" alt="CRDB Bank" loading="lazy" decoding="async">
                                        </span>
                                        <span class="deposit-logo-chip deposit-logo-chip--dark" role="listitem">
                                            <img src="{{ asset('images/deposit-providers/nmb.png') }}" alt="NMB Bank" loading="lazy" decoding="async">
                                        </span>
                                        <span class="deposit-logo-chip" role="listitem">
                                            <img src="{{ asset('images/deposit-providers/nbc.svg') }}" alt="NBC Bank" loading="lazy" decoding="async">
                                        </span>
                                        <span class="deposit-logo-chip deposit-logo-chip--dark" role="listitem">
                                            <img src="{{ asset('images/deposit-providers/selcom.png') }}" alt="Selcom" loading="lazy" decoding="async">
                                        </span>
                                    </div>
                                </div>

                                <div class="deposit-bank-fields">
                                    <div class="deposit-field">
                                        <label for="bank_name">Your bank</label>
                                        <input
                                            class="deposit-text-input"
                                            id="bank_name"
                                            name="bank_name"
                                            type="text"
                                            autocomplete="organization"
                                            maxlength="120"
                                            placeholder="e.g. Your bank name"
                                            value="{{ old('bank_name') }}"
                                            required
                                        >
                                        @error('bank_name')<span class="deposit-field-error">{{ $message }}</span>@enderror
                                    </div>

                                    <div class="deposit-field">
                                        <label for="account_holder_name">Account holder name</label>
                                        <input
                                            class="deposit-text-input"
                                            id="account_holder_name"
                                            name="account_holder_name"
                                            type="text"
                                            autocomplete="name"
                                            maxlength="120"
                                            placeholder="Name on the sending account"
                                            value="{{ old('account_holder_name') }}"
                                            required
                                        >
                                        @error('account_holder_name')<span class="deposit-field-error">{{ $message }}</span>@enderror
                                    </div>

                                    <div class="deposit-field">
                                        <label for="bank_amount">Amount transferred</label>
                                        <div class="deposit-input-wrap deposit-amount-wrap">
                                            <span>TZS</span>
                                            <input
                                                id="bank_amount"
                                                name="amount"
                                                type="number"
                                                min="1"
                                                step="0.01"
                                                inputmode="decimal"
                                                placeholder="Enter amount"
                                                value="{{ old('amount') }}"
                                                required
                                            >
                                        </div>
                                        @error('amount')<span class="deposit-field-error">{{ $message }}</span>@enderror
                                    </div>

                                    <div class="deposit-field">
                                        <label for="transaction_reference">Bank transaction reference</label>
                                        <input
                                            class="deposit-text-input"
                                            id="transaction_reference"
                                            name="transaction_reference"
                                            type="text"
                                            autocomplete="off"
                                            maxlength="100"
                                            placeholder="Enter reference from your receipt"
                                            value="{{ old('transaction_reference') }}"
                                            required
                                        >
                                        @error('transaction_reference')<span class="deposit-field-error">{{ $message }}</span>@enderror
                                    </div>

                                    <div class="deposit-field">
                                        <label for="transfer_date">Transfer date</label>
                                        <input
                                            class="deposit-text-input"
                                            id="transfer_date"
                                            name="transfer_date"
                                            type="date"
                                            max="{{ now()->toDateString() }}"
                                            value="{{ old('transfer_date') }}"
                                            required
                                        >
                                        @error('transfer_date')<span class="deposit-field-error">{{ $message }}</span>@enderror
                                    </div>
                                </div>

                                <label class="deposit-confirmation">
                                    <input type="checkbox" name="transfer_completed" value="1" @checked(old('transfer_completed')) required>
                                    <span>I confirm I’ve sent this transfer to Airlipa’s official bank account.</span>
                                </label>
                                @error('transfer_completed')<span class="deposit-field-error">{{ $message }}</span>@enderror

                                <div class="deposit-bank-warning" role="note">
                                    <svg viewBox="0 0 24 24" fill="none"><path d="M12 9v4M12 17h.01"/><path d="M10.3 3.9 2.8 17a2 2 0 0 0 1.7 3h15a2 2 0 0 0 1.7-3l-7.5-13a2 2 0 0 0-3.4-.1z"/></svg>
                                    <span>Only submit after transferring to verified Airlipa bank details. Never enter your bank password, PIN, or one-time code here.</span>
                                </div>

                                <button class="deposit-submit" type="submit">
                                    Submit for verification
                                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                                </button>
                                <p class="deposit-disclaimer">Your wallet is not credited until the transfer is verified.</p>
                            </form>
                        </section>
                    </section>

                    <aside class="deposit-info-column">
                        <section class="deposit-info-card">
                            <span class="deposit-info-icon">
                                <svg viewBox="0 0 24 24" fill="none"><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/><path d="m9 12 2 2 4-4"/></svg>
                            </span>
                            <h2>Deposit securely</h2>
                            <p>Only follow payment instructions shown by Airlipa. Never share your mobile-money PIN with anyone.</p>
                        </section>
                        <section class="deposit-steps-card" data-mobile-money-info @if ($bankDepositActive) hidden @endif>
                            <h2>How it works</h2>
                            <ol>
                                <li><span>1</span><div><strong>Enter your details</strong><small>Add the amount and mobile-money number.</small></div></li>
                                <li><span>2</span><div><strong>Review the prompt</strong><small>Check the amount on your phone.</small></div></li>
                                <li><span>3</span><div><strong>Approve to finish</strong><small>Your wallet updates after confirmation.</small></div></li>
                            </ol>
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
            menuButton.setAttribute('aria-expanded', String(isOpen));
        });
        overlay?.addEventListener('click', closeMenu);

        const depositTabs = [...document.querySelectorAll('[data-deposit-tab]')];
        const depositPanels = [...document.querySelectorAll('[data-deposit-panel]')];

        const activateDepositTab = (tab) => {
            depositTabs.forEach((item) => {
                const isActive = item === tab;
                item.classList.toggle('is-active', isActive);
                item.setAttribute('aria-selected', String(isActive));
                item.tabIndex = isActive ? 0 : -1;
            });

            depositPanels.forEach((panel) => {
                panel.hidden = panel.dataset.depositPanel !== tab.dataset.depositTab;
            });

            document.querySelectorAll('[data-mobile-money-info]').forEach((item) => {
                item.hidden = tab.dataset.depositTab !== 'mobile-money';
            });
        };

        depositTabs.forEach((tab, index) => {
            tab.addEventListener('click', () => activateDepositTab(tab));
            tab.addEventListener('keydown', (event) => {
                if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
                    event.preventDefault();
                    const offset = event.key === 'ArrowRight' ? 1 : -1;
                    const nextTab = depositTabs[(index + offset + depositTabs.length) % depositTabs.length];
                    activateDepositTab(nextTab);
                    nextTab.focus();
                }
            });
        });
    </script>
@endsection
