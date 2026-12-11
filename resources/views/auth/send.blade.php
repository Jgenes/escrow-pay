@extends('auth.dashboard-layout')

@section('title', 'Send money | Airlipa')

@section('content')
    @php
        $activeSendTab = old('send_method', session('active_send_tab', 'mobile_money'));
        if (! in_array($activeSendTab, \App\Services\DemoTransferService::METHODS, true)) {
            $activeSendTab = 'mobile_money';
        }
    @endphp

    <div class="account-shell">
        @include('auth.partials.account-sidebar', ['activeItem' => 'send'])

        <div class="account-workspace">
            @include('auth.partials.account-topbar', ['pageTitle' => 'Send'])

            <main class="account-main send-main">
                <div class="deposit-page-heading">
                    <div>
                        <a class="deposit-back-link" href="{{ route('dashboard') }}">
                            <svg viewBox="0 0 24 24" fill="none"><path d="m15 18-6-6 6-6"/></svg>
                            Back to dashboard
                        </a>
                        <p>Demo wallet transfer</p>
                        <h1>Send money</h1>
                        <span>Choose a destination and try a simulated transfer.</span>
                    </div>
                    <div class="deposit-heading-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none"><path d="M21 3 10 14M21 3l-7 18-4-7-7-4 18-7z"/></svg>
                    </div>
                </div>

                <div class="send-demo-notice" role="note">
                    <strong>Demo only — no real money moves.</strong>
                    Transfers update a separate sample balance. Mobile-money and bank transfers do not contact providers or send funds.
                </div>

                @if (session('send_notice'))
                    <div class="deposit-notice" role="status">{{ session('send_notice') }}</div>
                @endif

                <div class="deposit-content-grid send-content-grid">
                    <section class="deposit-form-card" aria-labelledby="send-form-title">
                        <div class="deposit-card-heading">
                            <div>
                                <span>01</span>
                                <div>
                                    <h2 id="send-form-title">Transfer details</h2>
                                    <p>Select how you want to send your demo funds.</p>
                                </div>
                            </div>
                            <span class="deposit-secure-label">
                                <svg viewBox="0 0 24 24" fill="none"><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/><path d="m9 12 2 2 4-4"/></svg>
                                Demo
                            </span>
                        </div>

                        <div class="deposit-tabs send-tabs" role="tablist" aria-label="Send method">
                            <button
                                class="deposit-tab {{ $activeSendTab === 'mobile_money' ? 'is-active' : '' }}"
                                id="mobile-money-tab"
                                type="button"
                                role="tab"
                                aria-selected="{{ $activeSendTab === 'mobile_money' ? 'true' : 'false' }}"
                                aria-controls="mobile-money-panel"
                                data-send-tab="mobile_money"
                                tabindex="{{ $activeSendTab === 'mobile_money' ? '0' : '-1' }}"
                            >
                                <svg viewBox="0 0 24 24" fill="none"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 7h6M10 17h4"/></svg>
                                Mobile money
                            </button>
                            <button
                                class="deposit-tab {{ $activeSendTab === 'bank' ? 'is-active' : '' }}"
                                id="bank-tab"
                                type="button"
                                role="tab"
                                aria-selected="{{ $activeSendTab === 'bank' ? 'true' : 'false' }}"
                                aria-controls="bank-panel"
                                data-send-tab="bank"
                                tabindex="{{ $activeSendTab === 'bank' ? '0' : '-1' }}"
                            >
                                <svg viewBox="0 0 24 24" fill="none"><path d="M3 10h18M5 10V7l7-4 7 4v3M5 20v-7M9 20v-7M15 20v-7M19 20v-7M3 20h18"/></svg>
                                Bank
                            </button>
                            <button
                                class="deposit-tab {{ $activeSendTab === 'airlipa' ? 'is-active' : '' }}"
                                id="airlipa-tab"
                                type="button"
                                role="tab"
                                aria-selected="{{ $activeSendTab === 'airlipa' ? 'true' : 'false' }}"
                                aria-controls="airlipa-panel"
                                data-send-tab="airlipa"
                                tabindex="{{ $activeSendTab === 'airlipa' ? '0' : '-1' }}"
                            >
                                <svg viewBox="0 0 24 24" fill="none"><path d="M5 17.5 11.1 5.8a1 1 0 0 1 1.8 0L19 17.5M8.2 12.5h7.6"/></svg>
                                Airlipa
                            </button>
                        </div>

                        <section
                            class="deposit-tab-panel send-tab-panel"
                            id="mobile-money-panel"
                            role="tabpanel"
                            aria-labelledby="mobile-money-tab"
                            data-send-panel="mobile_money"
                            @if ($activeSendTab !== 'mobile_money') hidden @endif
                        >
                            <form class="deposit-form" method="POST" action="{{ route('send.store') }}">
                                @csrf
                                <input type="hidden" name="send_method" value="mobile_money">

                                <div class="deposit-provider-row deposit-mobile-provider-row">
                                    <span>Mobile money provider</span>
                                    <div class="deposit-logo-row" role="list" aria-label="Mobile money providers">
                                        <span class="deposit-logo-chip" role="listitem"><img src="{{ asset('images/deposit-providers/mpesa.png') }}" alt="M-Pesa" loading="lazy" decoding="async"></span>
                                        <span class="deposit-logo-chip" role="listitem"><img src="{{ asset('images/deposit-providers/mixx-by-yas.png') }}" alt="Mixx by Yas" loading="lazy" decoding="async"></span>
                                        <span class="deposit-logo-chip" role="listitem"><img src="{{ asset('images/deposit-providers/airtel.svg') }}" alt="Airtel Money" loading="lazy" decoding="async"></span>
                                        <span class="deposit-logo-chip deposit-logo-chip--dark" role="listitem"><img src="{{ asset('images/deposit-providers/selcom.png') }}" alt="Selcom" loading="lazy" decoding="async"></span>
                                    </div>
                                </div>

                                <div class="deposit-field">
                                    <label for="mobile_provider">Provider</label>
                                    <div class="deposit-select-wrap">
                                        <select id="mobile_provider" name="mobile_provider" required>
                                            @foreach ($mobileProviders as $provider => $label)
                                                <option value="{{ $provider }}" @selected(old('mobile_provider') === $provider)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m7 10 5 5 5-5"/></svg>
                                    </div>
                                    @error('mobile_provider')<span class="deposit-field-error">{{ $message }}</span>@enderror
                                </div>

                                <div class="deposit-field">
                                    <label for="mobile_recipient_phone">Recipient mobile number</label>
                                    <div class="deposit-input-wrap deposit-phone-wrap">
                                        <span class="deposit-phone-prefix"><strong>TZ</strong> +255</span>
                                        <input id="mobile_recipient_phone" name="recipient_phone" type="tel" inputmode="numeric" autocomplete="tel-national" pattern="[0-9]{9}" maxlength="9" placeholder="712 345 678" value="{{ old('recipient_phone') }}" required>
                                    </div>
                                    @error('recipient_phone')<span class="deposit-field-error">{{ $message }}</span>@enderror
                                </div>

                                <div class="deposit-field">
                                    <label for="mobile_amount">Amount to send</label>
                                    <div class="deposit-input-wrap deposit-amount-wrap">
                                        <span>TZS</span>
                                        <input id="mobile_amount" name="amount" type="number" min="1" max="{{ \App\Services\DemoTransferService::MAX_TRANSFER_AMOUNT }}" step="1" inputmode="numeric" placeholder="Enter amount" value="{{ old('amount') }}" required>
                                    </div>
                                    <small>Maximum TZS {{ number_format(\App\Services\DemoTransferService::MAX_TRANSFER_AMOUNT) }} per transfer. Demo fee: 1%, minimum TZS 500 and maximum TZS 5,000.</small>
                                    @error('amount')<span class="deposit-field-error">{{ $message }}</span>@enderror
                                </div>

                                <button class="deposit-submit" type="submit">
                                    Simulate mobile money send
                                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                                </button>
                                <p class="deposit-disclaimer">No provider prompt will be sent. Only your demo balance is updated.</p>
                            </form>
                        </section>

                        <section
                            class="deposit-tab-panel send-tab-panel"
                            id="bank-panel"
                            role="tabpanel"
                            aria-labelledby="bank-tab"
                            data-send-panel="bank"
                            @if ($activeSendTab !== 'bank') hidden @endif
                        >
                            <form class="deposit-form" method="POST" action="{{ route('send.store') }}">
                                @csrf
                                <input type="hidden" name="send_method" value="bank">

                                <div class="deposit-provider-row deposit-bank-provider-row">
                                    <span>Bank and payment providers</span>
                                    <div class="deposit-logo-row" role="list" aria-label="Bank providers">
                                        <span class="deposit-logo-chip" role="listitem"><img src="{{ asset('images/deposit-providers/crdb.svg') }}" alt="CRDB Bank" loading="lazy" decoding="async"></span>
                                        <span class="deposit-logo-chip deposit-logo-chip--dark" role="listitem"><img src="{{ asset('images/deposit-providers/nmb.png') }}" alt="NMB Bank" loading="lazy" decoding="async"></span>
                                        <span class="deposit-logo-chip" role="listitem"><img src="{{ asset('images/deposit-providers/nbc.svg') }}" alt="NBC Bank" loading="lazy" decoding="async"></span>
                                        <span class="deposit-logo-chip deposit-logo-chip--dark" role="listitem"><img src="{{ asset('images/deposit-providers/selcom.png') }}" alt="Selcom" loading="lazy" decoding="async"></span>
                                    </div>
                                </div>

                                <div class="deposit-field">
                                    <label for="bank_provider">Bank</label>
                                    <div class="deposit-select-wrap">
                                        <select id="bank_provider" name="bank_provider" required>
                                            @foreach ($bankProviders as $provider => $label)
                                                <option value="{{ $provider }}" @selected(old('bank_provider') === $provider)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m7 10 5 5 5-5"/></svg>
                                    </div>
                                    @error('bank_provider')<span class="deposit-field-error">{{ $message }}</span>@enderror
                                </div>

                                <div class="deposit-field">
                                    <label for="recipient_name">Recipient account name</label>
                                    <input class="deposit-text-input" id="recipient_name" name="recipient_name" type="text" autocomplete="off" maxlength="120" placeholder="Name on the recipient account" value="{{ old('recipient_name') }}" required>
                                    @error('recipient_name')<span class="deposit-field-error">{{ $message }}</span>@enderror
                                </div>

                                <div class="deposit-field">
                                    <label for="account_number">Recipient account number</label>
                                    <input class="deposit-text-input" id="account_number" name="account_number" type="text" inputmode="numeric" autocomplete="off" maxlength="20" pattern="[0-9]{6,20}" placeholder="Enter account number" required>
                                    <small>For this demo, only the last four digits are kept in transfer history.</small>
                                    @error('account_number')<span class="deposit-field-error">{{ $message }}</span>@enderror
                                </div>

                                <div class="deposit-field">
                                    <label for="bank_amount">Amount to send</label>
                                    <div class="deposit-input-wrap deposit-amount-wrap">
                                        <span>TZS</span>
                                        <input id="bank_amount" name="amount" type="number" min="1" max="{{ \App\Services\DemoTransferService::MAX_TRANSFER_AMOUNT }}" step="1" inputmode="numeric" placeholder="Enter amount" value="{{ old('amount') }}" required>
                                    </div>
                                    <small>Maximum TZS {{ number_format(\App\Services\DemoTransferService::MAX_TRANSFER_AMOUNT) }} per transfer. Demo fee: 1%, minimum TZS 500 and maximum TZS 5,000.</small>
                                    @error('amount')<span class="deposit-field-error">{{ $message }}</span>@enderror
                                </div>

                                <button class="deposit-submit" type="submit">
                                    Simulate bank send
                                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                                </button>
                                <p class="deposit-disclaimer">No bank transfer will be initiated. Only your demo balance is updated.</p>
                            </form>
                        </section>

                        <section
                            class="deposit-tab-panel send-tab-panel"
                            id="airlipa-panel"
                            role="tabpanel"
                            aria-labelledby="airlipa-tab"
                            data-send-panel="airlipa"
                            @if ($activeSendTab !== 'airlipa') hidden @endif
                        >
                            <form class="deposit-form" method="POST" action="{{ route('send.store') }}">
                                @csrf
                                <input type="hidden" name="send_method" value="airlipa">

                                <div class="deposit-bank-intro">
                                    <span class="deposit-bank-icon">
                                        <svg viewBox="0 0 24 24" fill="none"><path d="M5 17.5 11.1 5.8a1 1 0 0 1 1.8 0L19 17.5M8.2 12.5h7.6"/></svg>
                                    </span>
                                    <div>
                                        <h3>Send to an Airlipa user</h3>
                                        <p>Use their registered phone number or permanent Airlipa control number.</p>
                                    </div>
                                </div>

                                <div class="deposit-field">
                                    <label for="airlipa_recipient_identifier">Recipient phone or control number</label>
                                    <input class="deposit-text-input" id="airlipa_recipient_identifier" name="recipient_identifier" type="text" inputmode="numeric" autocomplete="off" pattern="[0-9]{9}|[0-9]{12}" maxlength="12" placeholder="9-digit phone or 12-digit code" value="{{ old('recipient_identifier') }}" required>
                                    <small>Enter a 9-digit Tanzania phone number or a 12-digit Airlipa personal control number.</small>
                                    @error('recipient_identifier')<span class="deposit-field-error">{{ $message }}</span>@enderror
                                </div>

                                <div class="deposit-field">
                                    <label for="airlipa_amount">Amount to send</label>
                                    <div class="deposit-input-wrap deposit-amount-wrap">
                                        <span>TZS</span>
                                        <input id="airlipa_amount" name="amount" type="number" min="1" max="{{ \App\Services\DemoTransferService::MAX_TRANSFER_AMOUNT }}" step="1" inputmode="numeric" placeholder="Enter amount" value="{{ old('amount') }}" required>
                                    </div>
                                    <small>Maximum TZS {{ number_format(\App\Services\DemoTransferService::MAX_TRANSFER_AMOUNT) }} per transfer. No fee for Airlipa demo transfers.</small>
                                    @error('amount')<span class="deposit-field-error">{{ $message }}</span>@enderror
                                </div>

                                <button class="deposit-submit" type="submit">
                                    Simulate Airlipa send
                                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                                </button>
                                <p class="deposit-disclaimer">The demo amount moves between sample Airlipa balances only.</p>
                            </form>
                        </section>
                    </section>

                    <aside class="send-info-column">
                        <section class="send-balance-card">
                            <span class="send-balance-icon">
                                <svg viewBox="0 0 24 24" fill="none"><rect x="3" y="6" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h3"/></svg>
                            </span>
                            <p>Available demo balance</p>
                            <strong>TZS {{ number_format($wallet->balance) }}</strong>
                            <small>This sample ledger is separate from any real wallet.</small>
                        </section>

                        @if ($user->phone_number)
                            <section class="deposit-info-card">
                                <span class="deposit-info-icon">
                                    <svg viewBox="0 0 24 24" fill="none"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 7h6M10 17h4"/></svg>
                                </span>
                                <h2>Your Airlipa number</h2>
                                <p>Share +255 {{ $user->phone_number }} with other users to receive demo transfers.</p>
                            </section>
                        @else
                            <section class="send-phone-card">
                                <h2>Add your Airlipa number</h2>
                                <p>Older accounts need a number before they can receive Airlipa demo transfers.</p>
                                <form method="POST" action="{{ route('send.phone-number.store') }}">
                                    @csrf
                                    <label for="phone_number">Tanzania mobile number</label>
                                    <div class="deposit-input-wrap deposit-phone-wrap">
                                        <span class="deposit-phone-prefix"><strong>TZ</strong> +255</span>
                                        <input id="phone_number" name="phone_number" type="tel" inputmode="numeric" autocomplete="tel-national" pattern="[0-9]{9}" maxlength="9" placeholder="712 345 678" value="{{ old('phone_number') }}" required>
                                    </div>
                                    @error('phone_number')<span class="deposit-field-error">{{ $message }}</span>@enderror
                                    <button class="deposit-submit" type="submit">Save number</button>
                                </form>
                            </section>
                        @endif

                        <section class="deposit-steps-card send-rules-card">
                            <h2>Demo transfer limits</h2>
                            <ol>
                                <li><span>1</span><div><strong>Per transfer</strong><small>Up to TZS {{ number_format(\App\Services\DemoTransferService::MAX_TRANSFER_AMOUNT) }}.</small></div></li>
                                <li><span>2</span><div><strong>Daily total</strong><small>Up to TZS {{ number_format(\App\Services\DemoTransferService::DAILY_SEND_LIMIT) }} sent per day.</small></div></li>
                                <li><span>3</span><div><strong>External demo fee</strong><small>1%, with a TZS 500 minimum and TZS 5,000 maximum. Airlipa demo sends are free.</small></div></li>
                            </ol>
                        </section>
                    </aside>
                </div>

                <section class="send-history-card" aria-labelledby="send-history-title">
                    <div class="account-panel-heading">
                        <div>
                            <p>Demo ledger</p>
                            <h2 id="send-history-title">Recent transfers</h2>
                        </div>
                        <span class="send-history-label">No real transactions</span>
                    </div>

                    @forelse ($recentTransfers as $transfer)
                        @php
                            $isIncoming = $transfer->recipient_user_id === $user->getKey();
                            $providerLabels = $transfer->method === 'bank' ? $bankProviders : $mobileProviders;
                            $methodLabel = match ($transfer->method) {
                                'mobile_money' => 'Mobile money',
                                'bank' => 'Bank',
                                default => 'Airlipa',
                            };
                            $counterparty = $isIncoming
                                ? ($transfer->sender?->phone_number ?? 'Airlipa user')
                                : ($transfer->method === 'airlipa'
                                    ? ($transfer->recipient?->name ?? 'Airlipa user')
                                    : ($transfer->recipient_phone
                                    ? '+255 '.$transfer->recipient_phone
                                    : ($transfer->recipient_account_last_four
                                        ? 'Account ending '.$transfer->recipient_account_last_four
                                        : 'Demo recipient')));
                        @endphp
                        <div class="send-history-row">
                            <span class="send-history-type-icon">
                                <svg viewBox="0 0 24 24" fill="none">
                                    @if ($isIncoming)
                                        <path d="M12 3v18M8 17l4 4 4-4"/>
                                    @else
                                        <path d="M12 21V3M16 7l-4-4-4 4"/>
                                    @endif
                                </svg>
                            </span>
                            <div class="send-history-copy">
                                <strong>{{ $methodLabel }}{{ $transfer->provider ? ' · '.($providerLabels[$transfer->provider] ?? strtoupper($transfer->provider)) : '' }}</strong>
                                <small>{{ $isIncoming ? 'From' : 'To' }} {{ $counterparty }} · {{ $transfer->created_at->format('M j, Y · g:i A') }}</small>
                            </div>
                            <div class="send-history-amount">
                                <strong>{{ $isIncoming ? '+' : '-' }} TZS {{ number_format($transfer->amount) }}</strong>
                                <small>Simulated · Fee TZS {{ number_format($transfer->fee) }}</small>
                            </div>
                        </div>
                    @empty
                        <div class="send-history-empty">
                            <strong>No demo transfers yet</strong>
                            <span>Your simulated sends and receives will appear here.</span>
                        </div>
                    @endforelse
                </section>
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

        const sendTabs = [...document.querySelectorAll('[data-send-tab]')];
        const sendPanels = [...document.querySelectorAll('[data-send-panel]')];

        const activateSendTab = (tab) => {
            sendTabs.forEach((item) => {
                const isActive = item === tab;
                item.classList.toggle('is-active', isActive);
                item.setAttribute('aria-selected', String(isActive));
                item.tabIndex = isActive ? 0 : -1;
            });

            sendPanels.forEach((panel) => {
                panel.hidden = panel.dataset.sendPanel !== tab.dataset.sendTab;
            });
        };

        sendTabs.forEach((tab, index) => {
            tab.addEventListener('click', () => activateSendTab(tab));
            tab.addEventListener('keydown', (event) => {
                if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
                    event.preventDefault();
                    const offset = event.key === 'ArrowRight' ? 1 : -1;
                    const nextTab = sendTabs[(index + offset + sendTabs.length) % sendTabs.length];
                    activateSendTab(nextTab);
                    nextTab.focus();
                }
            });
        });
    </script>
@endsection
