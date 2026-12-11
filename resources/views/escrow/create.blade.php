@extends('auth.dashboard-layout')

@section('title', 'New escrow transaction | Airlipa')

@section('content')
    <div class="account-shell">
        @include('auth.partials.account-sidebar', ['user' => $user ?? auth()->user(), 'activeItem' => 'escrow'])

        <div class="account-workspace">
            @include('auth.partials.account-topbar', ['user' => $user ?? auth()->user(), 'pageTitle' => 'New transaction'])

            <main class="account-main escrow-main escrow-create-page">
                <header class="escrow-page-header">
                    <div>
                        <p class="escrow-eyebrow">Guided setup</p>
                        <h1>Create escrow transaction</h1>
                        <p class="escrow-page-subtitle">Set clear terms, invite the other party and secure payment until the agreement is fulfilled.</p>
                    </div>
                    <a class="escrow-btn escrow-btn-secondary" href="{{ route('escrow.index') }}">
                        <svg viewBox="0 0 24 24" fill="none"><path d="m15 18-6-6 6-6"/></svg>
                        Back to transactions
                    </a>
                </header>

                @if($errors->any())
                    <div class="escrow-alert escrow-alert-error">
                        <strong>Please fix the following:</strong>
                        <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endif

                <ol class="escrow-wizard-steps" id="wizard-steps">
                    <li class="escrow-wizard-step active" data-step="1"><span>1</span> Industry</li>
                    <li class="escrow-wizard-step" data-step="2"><span>2</span> Type</li>
                    <li class="escrow-wizard-step" data-step="3"><span>3</span> Parties</li>
                    <li class="escrow-wizard-step" data-step="4"><span>4</span> Agreement</li>
                    <li class="escrow-wizard-step" data-step="5"><span>5</span> Milestones</li>
                    <li class="escrow-wizard-step" data-step="6"><span>6</span> Funding &amp; release</li>
                    <li class="escrow-wizard-step" data-step="7"><span>7</span> Review</li>
                    <li class="escrow-wizard-step" data-step="8"><span>8</span> Send</li>
                </ol>

                <form method="POST" action="{{ route('escrow.store') }}" class="escrow-wizard-form" id="wizard-form">
                    @csrf

                    {{-- Step 1: industry --}}
                    <section class="escrow-wizard-panel active" data-panel="1">
                        <h2>Select industry</h2>
                        <p class="escrow-wizard-hint">The engine adapts requirements and templates to your industry.</p>
                        <div class="escrow-industry-grid">
                            @forelse($templates->groupBy('industry') as $industry => $group)
                                <label class="escrow-industry-card">
                                    <input type="radio" name="industry" value="{{ $industry }}" @checked(old('industry') === $industry) required>
                                    <strong>{{ ucfirst(strtolower($industry)) }}</strong>
                                    <small>{{ $group->count() }} template{{ $group->count() > 1 ? 's' : '' }}</small>
                                </label>
                            @empty
                                <div class="escrow-alert escrow-alert-error">
                                    No industry templates are configured yet. Run
                                    <code>php artisan migrate</code> or
                                    <code>php artisan db:seed --class=EscrowTemplateSeeder</code>
                                    to load the default industry catalog, then reload this page.
                                </div>
                            @endforelse
                        </div>
                        @error('industry')<span class="escrow-field-error">{{ $message }}</span>@enderror
                    </section>

                    {{-- Step 2: transaction type / template --}}
                    <section class="escrow-wizard-panel" data-panel="2">
                        <h2>Select transaction type</h2>
                        <p class="escrow-wizard-hint">Templates prefill milestones and release conditions for common deals.</p>
                        <div class="escrow-field">
                            <label for="template_code">Template</label>
                            <select name="template_code" id="template_code">
                                <option value="">Custom transaction</option>
                                @foreach($templates as $template)
                                    <option value="{{ $template->code }}" data-industry="{{ $template->industry }}" data-type="{{ $template->transaction_type }}" @selected(old('template_code') === $template->code)>{{ $template->name }} — {{ $template->description }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="escrow-field">
                            <label for="transaction_type">Transaction type</label>
                            <input type="text" name="transaction_type" id="transaction_type" value="{{ old('transaction_type', 'SERVICE') }}" maxlength="32" required>
                        </div>
                    </section>

                    {{-- Step 3: parties --}}
                    <section class="escrow-wizard-panel" data-panel="3">
                        <h2>Enter parties</h2>
                        <p class="escrow-wizard-hint">You are the paying party. Invite the receiving party by their Airlipa account email.</p>
                        <div class="escrow-field">
                            <label for="payee_email">Receiving party email</label>
                            <input type="email" name="payee_email" id="payee_email" value="{{ old('payee_email') }}" required>
                        </div>
                        <div class="escrow-field">
                            <label for="payee_share">Distribution share (%)</label>
                            <input type="number" name="payee_share" id="payee_share" value="{{ old('payee_share', 100) }}" min="0.01" max="100" step="0.01">
                        </div>
                    </section>

                    {{-- Step 4: agreement --}}
                    <section class="escrow-wizard-panel" data-panel="4">
                        <h2>Define agreement</h2>
                        <div class="escrow-field">
                            <label for="title">Title</label>
                            <input type="text" name="title" id="title" value="{{ old('title') }}" maxlength="200" required>
                        </div>
                        <div class="escrow-field">
                            <label for="description">Description of the service or goods</label>
                            <textarea name="description" id="description" rows="4" maxlength="5000">{{ old('description') }}</textarea>
                        </div>
                        <div class="escrow-field">
                            <label for="terms">Terms and conditions</label>
                            <textarea name="terms" id="terms" rows="3" maxlength="5000">{{ old('terms') }}</textarea>
                        </div>
                        <div class="escrow-field-row">
                            <div class="escrow-field">
                                <label for="amount">Amount</label>
                                <input type="number" name="amount" id="amount" value="{{ old('amount') }}" min="1" step="0.01" required>
                            </div>
                            <div class="escrow-field">
                                <label for="currency">Currency</label>
                                <select name="currency" id="currency">
                                    @foreach($currencies as $code => $meta)
                                        <option value="{{ $code }}" @selected(old('currency', config('escrow.default_currency')) === $code)>{{ $code }} — {{ $meta['name'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </section>

                    {{-- Step 5: milestones --}}
                    <section class="escrow-wizard-panel" data-panel="5">
                        <h2>Configure milestones and deliverables</h2>
                        <p class="escrow-wizard-hint">Split the project into independently approvable milestones, or run a single-step deal. Milestone amounts must add up to the transaction amount.</p>
                        <div id="milestone-list">
                            <div class="escrow-milestone-row">
                                <input type="text" name="milestones[0][name]" placeholder="Milestone name" value="{{ old('milestones.0.name') }}">
                                <input type="number" name="milestones[0][amount]" placeholder="Amount" min="0" step="0.01" value="{{ old('milestones.0.amount') }}">
                                <input type="date" name="milestones[0][due_date]" value="{{ old('milestones.0.due_date') }}">
                                <input type="text" name="milestones[0][description]" placeholder="Deliverables (optional)" value="{{ old('milestones.0.description') }}">
                            </div>
                        </div>
                        <button type="button" class="escrow-btn escrow-btn-secondary" id="add-milestone">+ Add milestone</button>
                        <p class="escrow-field-error" id="milestone-sum-error" hidden></p>
                    </section>

                    {{-- Step 6: funding and release --}}
                    <section class="escrow-wizard-panel" data-panel="6">
                        <h2>Configure funding and release conditions</h2>
                        <div class="escrow-field">
                            <label for="release_condition">Release condition</label>
                            <select name="release_condition" id="release_condition">
                                @foreach($releaseConditions as $condition)
                                    <option value="{{ $condition }}" @selected(old('release_condition') === $condition)>{{ ucwords(strtolower(str_replace('_', ' ', $condition))) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="escrow-field-row">
                            <div class="escrow-field">
                                <label for="funding_deadline_at">Funding deadline</label>
                                <input type="date" name="funding_deadline_at" id="funding_deadline_at" value="{{ old('funding_deadline_at') }}">
                            </div>
                            <div class="escrow-field">
                                <label for="delivery_deadline_at">Delivery deadline</label>
                                <input type="date" name="delivery_deadline_at" id="delivery_deadline_at" value="{{ old('delivery_deadline_at') }}">
                            </div>
                        </div>
                        <label class="escrow-checkbox"><input type="checkbox" name="allow_partial_release" value="1" @checked(old('allow_partial_release', true))> Allow partial releases</label>
                        <label class="escrow-checkbox"><input type="checkbox" name="allow_partial_funding" value="1" @checked(old('allow_partial_funding'))> Allow partial funding</label>
                        <label class="escrow-checkbox"><input type="checkbox" name="allow_auto_release" value="1" @checked(old('allow_auto_release'))> Allow automatic release after the review period (never runs during disputes, holds or risk reviews)</label>
                    </section>

                    {{-- Step 7: review --}}
                    <section class="escrow-wizard-panel" data-panel="7">
                        <h2>Review transaction terms</h2>
                        <div class="escrow-review" id="review-summary">
                            <p class="escrow-wizard-hint">The summary updates as you complete the earlier steps.</p>
                        </div>
                    </section>

                    {{-- Step 8: send --}}
                    <section class="escrow-wizard-panel" data-panel="8">
                        <h2>Send invitation and create transaction</h2>
                        <p class="escrow-wizard-hint">The receiving party is notified immediately. The transaction opens for funding once they accept. Incomplete transactions remain drafts and can never be marked funded.</p>
                        <button type="submit" class="escrow-btn escrow-btn-primary escrow-btn-lg">Create transaction &amp; send invitation</button>
                    </section>

                    <div class="escrow-wizard-nav">
                        <button type="button" class="escrow-btn escrow-btn-secondary" id="wizard-prev" disabled>Previous</button>
                        <button type="button" class="escrow-btn escrow-btn-primary" id="wizard-next">Next</button>
                    </div>
                </form>
            </main>
        </div>
    </div>

    <script>
        (function () {
            const panels = Array.from(document.querySelectorAll('.escrow-wizard-panel'));
            const steps = Array.from(document.querySelectorAll('.escrow-wizard-step'));
            const prev = document.getElementById('wizard-prev');
            const next = document.getElementById('wizard-next');
            let current = 0;

            function show(index) {
                panels.forEach((p, i) => p.classList.toggle('active', i === index));
                steps.forEach((s, i) => {
                    s.classList.toggle('active', i === index);
                    s.classList.toggle('done', i < index);
                });
                prev.disabled = index === 0;
                next.style.display = index === panels.length - 1 ? 'none' : 'inline-flex';
                if (index === 6) renderReview();
            }

            prev.addEventListener('click', () => { if (current > 0) show(--current); });
            next.addEventListener('click', () => { if (current < panels.length - 1) show(++current); });
            steps.forEach((s, i) => s.addEventListener('click', () => { current = i; show(i); }));

            // Dynamic template selection: prefill type + milestone defaults
            const templateSelect = document.getElementById('template_code');
            const templates = @json($templates->keyBy('code'));
            templateSelect.addEventListener('change', () => {
                const template = templates[templateSelect.value];
                if (!template) return;
                document.getElementById('transaction_type').value = template.transaction_type;
                const release = document.getElementById('release_condition');
                if (template.config && template.config.release_condition) release.value = template.config.release_condition;
                const list = document.getElementById('milestone-list');
                list.innerHTML = '';
                (template.default_milestones || []).forEach((m, i) => {
                    const pct = (parseFloat(m.amount) || 0);
                    const row = document.createElement('div');
                    row.className = 'escrow-milestone-row';
                    row.innerHTML = `
                        <input type="text" name="milestones[${i}][name]" placeholder="Milestone name" value="${m.name}">
                        <input type="number" name="milestones[${i}][amount]" placeholder="Amount" min="0" step="0.01" data-pct="${pct}">
                        <input type="date" name="milestones[${i}][due_date]">
                        <input type="text" name="milestones[${i}][description]" placeholder="Deliverables (optional)" value="${m.description || ''}">`;
                    list.appendChild(row);
                });
                applyPercentages();
            });

            // Template milestone defaults are percentages of the deal amount.
            // Recompute them whenever the total changes, unless the user has
            // manually edited that row (tracked via the dirty flag).
            function applyPercentages() {
                const total = parseFloat(document.getElementById('amount').value);
                document.querySelectorAll('#milestone-list input[data-pct]').forEach((input) => {
                    if (input.dataset.dirty === '1') return;
                    const pct = parseFloat(input.dataset.pct) || 0;
                    input.value = (total > 0) ? (total * pct / 100).toFixed(2) : '';
                });
            }
            document.getElementById('amount').addEventListener('input', applyPercentages);
            document.getElementById('milestone-list').addEventListener('input', (event) => {
                if (event.target.matches('input[type=number]')) event.target.dataset.dirty = '1';
            });

            document.getElementById('add-milestone').addEventListener('click', () => {
                const list = document.getElementById('milestone-list');
                const i = list.children.length;
                const row = document.createElement('div');
                row.className = 'escrow-milestone-row';
                row.innerHTML = `
                    <input type="text" name="milestones[${i}][name]" placeholder="Milestone name">
                    <input type="number" name="milestones[${i}][amount]" placeholder="Amount" min="1" step="0.01">
                    <input type="date" name="milestones[${i}][due_date]">
                    <input type="text" name="milestones[${i}][description]" placeholder="Deliverables (optional)">`;
                list.appendChild(row);
            });

            function renderReview() {
                const form = document.getElementById('wizard-form');
                const data = new FormData(form);
                const rows = [
                    ['Industry', data.get('industry') || '—'],
                    ['Template', (templateSelect.selectedOptions[0] || {}).textContent || 'Custom'],
                    ['Type', data.get('transaction_type') || '—'],
                    ['Receiving party', data.get('payee_email') || '—'],
                    ['Title', data.get('title') || '—'],
                    ['Amount', `${data.get('currency') || ''} ${data.get('amount') || '—'}`],
                    ['Release condition', (data.get('release_condition') || '—').toString().replace(/_/g, ' ')],
                    ['Funding deadline', data.get('funding_deadline_at') || 'default'],
                    ['Delivery deadline', data.get('delivery_deadline_at') || 'default'],
                    ['Milestones', document.getElementById('milestone-list').children.length],
                    ['Partial release', data.get('allow_partial_release') ? 'Yes' : 'No'],
                    ['Partial funding', data.get('allow_partial_funding') ? 'Yes' : 'No'],
                    ['Auto release', data.get('allow_auto_release') ? 'Yes' : 'No'],
                ];
                document.getElementById('review-summary').innerHTML =
                    '<dl class="escrow-review-list">' + rows.map(([k, v]) => `<div><dt>${k}</dt><dd>${v}</dd></div>`).join('') + '</dl>';
            }

            // Before submitting: drop blank milestone rows and refuse a
            // milestone split that does not add up to the deal amount.
            document.getElementById('wizard-form').addEventListener('submit', (event) => {
                const list = document.getElementById('milestone-list');
                [...list.querySelectorAll('.escrow-milestone-row')].forEach((row) => {
                    const name = row.querySelector('input[name$="[name]"]').value.trim();
                    const amount = row.querySelector('input[name$="[amount]"]').value.trim();
                    if (name === '' && amount === '') row.remove();
                });
                const sumError = document.getElementById('milestone-sum-error');
                const rows = [...list.querySelectorAll('input[name$="[amount]"]')];
                const total = parseFloat(document.getElementById('amount').value) || 0;
                const sum = rows.reduce((acc, input) => acc + (parseFloat(input.value) || 0), 0);
                if (rows.length > 0 && Math.abs(sum - total) > 0.009) {
                    event.preventDefault();
                    sumError.textContent = `Milestone amounts must add up to the transaction amount (${total.toFixed(2)}). Current total: ${sum.toFixed(2)}.`;
                    sumError.hidden = false;
                    show(4);
                    return;
                }
                sumError.hidden = true;
            });

            show(0);
        })();
    </script>
@endsection
