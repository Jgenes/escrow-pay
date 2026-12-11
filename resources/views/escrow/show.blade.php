@extends('auth.dashboard-layout')

@section('title', $transaction->reference.' | Airlipa escrow')

@section('content')
    <div class="account-shell">
        @include('auth.partials.account-sidebar', ['user' => $user ?? auth()->user(), 'activeItem' => 'escrow'])

        <div class="account-workspace">
            @include('auth.partials.account-topbar', ['user' => $user ?? auth()->user(), 'pageTitle' => 'Transaction'])

            <main class="account-main">
                <div class="account-heading">
                    <div>
                        <p><code>{{ $transaction->reference }}</code> &middot; {{ ucfirst(strtolower($transaction->industry)) }} &middot; {{ $transaction->transaction_type }}</p>
                        <h1>{{ $transaction->title }}</h1>
                    </div>
                    <div class="account-heading-actions">
                        <form method="POST" action="{{ route('escrow.share.store', $transaction) }}" id="share-create-form">
                            @csrf
                            <button type="submit" class="escrow-btn escrow-btn-primary" id="share-contract-btn">Share the contract link</button>
                        </form>
                        <a class="account-chat-button" href="{{ route('escrow.index') }}">
                            <svg viewBox="0 0 24 24" fill="none"><path d="m15 18-6-6 6-6"/></svg>
                            Back to transactions
                        </a>
                    </div>
                </div>

                @if(session('status'))
                    <div class="escrow-alert escrow-alert-success">{{ session('status') }}</div>
                @endif
                @if($errors->any())
                    <div class="escrow-alert escrow-alert-error">
                        <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endif

                <section class="escrow-stat-grid">
                    <article class="account-stat-card">
                        <span class="account-stat-label">Agreed amount</span>
                        <strong>{{ $transaction->currency }} {{ number_format((float) $transaction->amount, 2) }}</strong>
                        <small>{{ $transaction->status->label() }}</small>
                    </article>
                    <article class="account-stat-card">
                        <span class="account-stat-label">Secured funds</span>
                        <strong>{{ $transaction->currency }} {{ number_format((float) $transaction->funded_amount, 2) }}</strong>
                        <small>{{ $transaction->fundingProgressPercent() }}% funded</small>
                    </article>
                    <article class="account-stat-card">
                        <span class="account-stat-label">Released</span>
                        <strong>{{ $transaction->currency }} {{ number_format((float) $transaction->released_amount, 2) }}</strong>
                        <small>Fees: {{ $transaction->currency }} {{ number_format((float) $transaction->fee_amount, 2) }}</small>
                    </article>
                    <article class="account-stat-card">
                        <span class="account-stat-label">Available in escrow</span>
                        <strong>{{ $transaction->currency }} {{ number_format((float) $transaction->availableAmount(), 2) }}</strong>
                        <small>Refunded: {{ $transaction->currency }} {{ number_format((float) $transaction->refunded_amount, 2) }}</small>
                    </article>
                </section>

                <div class="escrow-detail-layout">
                    <div class="escrow-detail-main">
                        <nav class="escrow-tabs" role="tablist">
                            <button class="escrow-tab active" data-tab="overview">Overview</button>
                            <button class="escrow-tab" data-tab="milestones">Milestones</button>
                            <button class="escrow-tab" data-tab="financial">Financial</button>
                            <button class="escrow-tab" data-tab="ledger">Ledger</button>
                            <button class="escrow-tab" data-tab="timeline">Timeline</button>
                            <button class="escrow-tab" data-tab="messages">Messages</button>
                            <button class="escrow-tab" data-tab="evidence">Evidence</button>
                            <button class="escrow-tab" data-tab="dispute">Dispute</button>
                            <button class="escrow-tab" data-tab="amendments">Amendments</button>
                        </nav>

                        {{-- OVERVIEW --}}
                        <section class="escrow-tab-panel active" data-panel="overview">
                            <h2>Transaction overview</h2>
                            <dl class="escrow-review-list">
                                <div><dt>Status</dt><dd><span class="escrow-status escrow-status-{{ strtolower($transaction->status->value) }}">{{ $transaction->status->label() }}</span></dd></div>
                                <div><dt>Risk level</dt><dd><span class="escrow-risk escrow-risk-{{ strtolower($transaction->risk_level) }}">{{ $transaction->risk_level }}</span></dd></div>
                                <div><dt>Release condition</dt><dd>{{ ucwords(strtolower(str_replace('_', ' ', $transaction->release_condition))) }}</dd></div>
                                <div><dt>Description</dt><dd>{{ $transaction->description ?: '—' }}</dd></div>
                                <div><dt>Terms</dt><dd>{{ $transaction->terms['body'] ?? '—' }}</dd></div>
                                <div><dt>Funding deadline</dt><dd>{{ $transaction->funding_deadline_at?->format('d M Y H:i') ?? '—' }}</dd></div>
                                <div><dt>Delivery deadline</dt><dd>{{ $transaction->delivery_deadline_at?->format('d M Y H:i') ?? '—' }}</dd></div>
                                <div><dt>Created by</dt><dd>{{ $transaction->creator->name }} on {{ $transaction->created_at->format('d M Y H:i') }}</dd></div>
                            </dl>

                            <h3>Parties and verification</h3>
                            <table class="escrow-table">
                                <thead><tr><th>Party</th><th>Role</th><th>Status</th><th>Share</th><th>Identity</th></tr></thead>
                                <tbody>
                                    @foreach($transaction->parties as $party)
                                        <tr>
                                            <td>{{ $party->user->name ?? $party->invitation_email ?? 'Pending invite' }}</td>
                                            <td>{{ $party->role->value }}</td>
                                            <td>{{ $party->status->value }}</td>
                                            <td>{{ $party->distribution_share !== null ? rtrim(rtrim(number_format((float) $party->distribution_share, 2), '0'), '.') . '%' : '—' }}</td>
                                            <td>{{ $party->user?->nida_verified_at ? 'Verified' : 'Unverified' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </section>

                        {{-- MILESTONES --}}
                        <section class="escrow-tab-panel" data-panel="milestones">
                            <h2>Milestones</h2>
                            @forelse($transaction->milestones as $milestone)
                                <article class="escrow-milestone-card">
                                    <header>
                                        <strong>#{{ $milestone->sequence }} {{ $milestone->name }}</strong>
                                        <span class="escrow-status escrow-status-{{ strtolower($milestone->status->value) }}">{{ ucwords(strtolower(str_replace('_', ' ', $milestone->status->value))) }}</span>
                                    </header>
                                    <p>{{ $milestone->description }}</p>
                                    <dl class="escrow-review-list">
                                        <div><dt>Amount</dt><dd>{{ $transaction->currency }} {{ number_format((float) $milestone->amount, 2) }}</dd></div>
                                        <div><dt>Released</dt><dd>{{ $transaction->currency }} {{ number_format((float) $milestone->released_amount, 2) }}</dd></div>
                                        <div><dt>Due</dt><dd>{{ $milestone->due_date?->format('d M Y') ?? '—' }}</dd></div>
                                        <div><dt>Acceptance criteria</dt><dd>{{ $milestone->acceptance_criteria ?: '—' }}</dd></div>
                                        <div><dt>Deliverables</dt><dd>{{ $milestone->deliverables->pluck('name')->join(', ') ?: '—' }}</dd></div>
                                    </dl>
                                    @if($milestone->attachments->isNotEmpty())
                                        <ul class="escrow-file-list">
                                            @foreach($milestone->attachments as $attachment)
                                                <li><a href="{{ route('escrow.evidence.download', [$transaction, $attachment]) }}">{{ $attachment->document_name }}</a> ({{ number_format($attachment->document_size / 1024, 1) }} KB)</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                    <div class="escrow-inline-actions">
                                        @if($isPayee && in_array($milestone->status, [\App\Enums\MilestoneStatus::PENDING, \App\Enums\MilestoneStatus::IN_PROGRESS, \App\Enums\MilestoneStatus::REVISION_REQUESTED], true))
                                            <form method="POST" action="{{ route('escrow.milestones.submit', [$transaction, $milestone]) }}" enctype="multipart/form-data">
                                                @csrf
                                                <input type="text" name="note" placeholder="Submission note">
                                                <input type="file" name="evidence[]" multiple>
                                                <button type="submit" class="escrow-btn escrow-btn-primary">Submit for review</button>
                                            </form>
                                        @endif
                                        @if($isPayer && in_array($milestone->status, [\App\Enums\MilestoneStatus::SUBMITTED, \App\Enums\MilestoneStatus::UNDER_REVIEW], true))
                                            <form method="POST" action="{{ route('escrow.milestones.approve', [$transaction, $milestone]) }}">
                                                @csrf
                                                <button type="submit" class="escrow-btn escrow-btn-primary">Approve milestone</button>
                                            </form>
                                            <form method="POST" action="{{ route('escrow.milestones.revision', [$transaction, $milestone]) }}">
                                                @csrf
                                                <input type="text" name="reason" placeholder="What needs revision?" required>
                                                <button type="submit" class="escrow-btn escrow-btn-secondary">Request revision</button>
                                            </form>
                                        @endif
                                        @if($canRelease && $milestone->status === \App\Enums\MilestoneStatus::APPROVED)
                                            <form method="POST" action="{{ route('escrow.release', $transaction) }}">
                                                @csrf
                                                <input type="hidden" name="milestone_id" value="{{ $milestone->id }}">
                                                <input type="hidden" name="payee_user_id" value="{{ $transaction->parties->firstWhere('role', \App\Enums\PartyRole::SELLER)->user_id }}">
                                                <input type="hidden" name="amount" value="{{ $milestone->releasableAmount() }}">
                                                <button type="submit" class="escrow-btn escrow-btn-primary">Release {{ $transaction->currency }} {{ number_format((float) $milestone->releasableAmount(), 2) }}</button>
                                            </form>
                                        @endif
                                    </div>
                                </article>
                            @empty
                                <p class="escrow-empty">No milestones — this is a single-step transaction.</p>
                            @endforelse
                        </section>

                        {{-- FINANCIAL --}}
                        <section class="escrow-tab-panel" data-panel="financial">
                            <h2>Funding history</h2>
                            <table class="escrow-table">
                                <thead><tr><th>Date</th><th>Amount</th><th>Source</th><th>Provider ref</th><th>Status</th></tr></thead>
                                <tbody>
                                    @forelse($transaction->fundings as $funding)
                                        <tr>
                                            <td>{{ $funding->created_at->format('d M Y H:i') }}</td>
                                            <td>{{ $funding->currency }} {{ number_format((float) $funding->amount, 2) }}</td>
                                            <td>{{ $funding->source }}</td>
                                            <td><code>{{ $funding->provider_reference ?: '—' }}</code></td>
                                            <td>{{ $funding->status->value }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="escrow-empty">No funding recorded yet.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>

                                    <h3>Payment attempts</h3>
                                    <table class="escrow-table">
                                        <thead><tr><th>Date</th><th>Method</th><th>Amount</th><th>Reference</th><th>Status</th></tr></thead>
                                        <tbody>
                                            @forelse($transaction->paymentAttempts as $attempt)
                                                <tr>
                                                    <td>{{ $attempt->created_at->format('d M Y H:i') }}</td>
                                                    <td>{{ $attempt->provider_code }}</td>
                                                    <td>{{ $attempt->currency }} {{ number_format((float) $attempt->amount, 2) }}</td>
                                                    <td><code>{{ $attempt->provider_reference ?: '—' }}</code></td>
                                                    <td>{{ $attempt->status->value }}</td>
                                                </tr>
                                            @empty
                                                <tr><td colspan="5" class="escrow-empty">No payment attempts yet.</td></tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                    @if(auth()->user()->hasEscrowAbility('escrow.funding.confirm'))
                                        @foreach($transaction->paymentAttempts->where('status', \App\Enums\PaymentAttemptStatus::PENDING) as $attempt)
                                            <form method="POST" action="{{ route('escrow.payments.confirm', [$transaction, $attempt]) }}" class="escrow-attempt-confirm">
                                                @csrf
                                                <p class="escrow-fund-note">Confirm {{ $attempt->currency }} {{ number_format((float) $attempt->amount, 2) }} ({{ $attempt->provider_reference }}) received?</p>
                                                <input type="text" name="reason" placeholder="Bank credit advice / confirmation reason" required>
                                                <button type="submit" class="escrow-btn escrow-btn-primary">Confirm payment received</button>
                                            </form>
                                        @endforeach
                                    @endif

                            <h2>Release history</h2>
                            <table class="escrow-table">
                                <thead><tr><th>Date</th><th>Payee</th><th>Amount</th><th>Fee</th><th>Reason</th></tr></thead>
                                <tbody>
                                    @forelse($transaction->releases as $release)
                                        <tr>
                                            <td>{{ $release->completed_at?->format('d M Y H:i') }}</td>
                                            <td>{{ $release->payee->name }}</td>
                                            <td>{{ $release->currency }} {{ number_format((float) $release->amount, 2) }}</td>
                                            <td>{{ number_format((float) $release->fee_amount, 2) }}</td>
                                            <td>{{ $release->reason ?: '—' }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="escrow-empty">No releases yet.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>

                            <h2>Refund history</h2>
                            <table class="escrow-table">
                                <thead><tr><th>Date</th><th>Amount</th><th>Reason</th></tr></thead>
                                <tbody>
                                    @forelse($transaction->refunds as $refund)
                                        <tr>
                                            <td>{{ $refund->completed_at?->format('d M Y H:i') }}</td>
                                            <td>{{ $refund->currency }} {{ number_format((float) $refund->amount, 2) }}</td>
                                            <td>{{ $refund->reason ?: '—' }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="3" class="escrow-empty">No refunds yet.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>

                            <h2>Transaction fees</h2>
                            <table class="escrow-table">
                                <thead><tr><th>Type</th><th>Basis points</th><th>Amount</th></tr></thead>
                                <tbody>
                                    @forelse($transaction->fees as $fee)
                                        <tr><td>{{ $fee->type }}</td><td>{{ $fee->basis_points }}</td><td>{{ $fee->currency }} {{ number_format((float) $fee->amount, 2) }}</td></tr>
                                    @empty
                                        <tr><td colspan="3" class="escrow-empty">No fees recorded yet.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </section>

                        {{-- LEDGER --}}
                        <section class="escrow-tab-panel" data-panel="ledger">
                            <h2>Ledger activity</h2>
                            <p class="escrow-wizard-hint">Immutable double-entry records. Corrections appear as reversal entries.</p>
                            @foreach($journalEntries as $entry)
                                <article class="escrow-ledger-entry">
                                    <header>
                                        <strong>{{ $entry->entry_no }}</strong>
                                        <span>{{ $entry->type }} &middot; {{ $entry->currency }} {{ number_format((float) $entry->total_amount, 2) }}</span>
                                    </header>
                                    <p>{{ $entry->description }}</p>
                                    <table class="escrow-table escrow-table-compact">
                                        <thead><tr><th>Account</th><th>Debit</th><th>Credit</th><th>Memo</th></tr></thead>
                                        <tbody>
                                            @foreach($journalLines->where('journal_entry_id', $entry->id) as $line)
                                                <tr>
                                                    <td>{{ $line->account_code }}</td>
                                                    <td>{{ $line->direction === 'DEBIT' ? number_format((float) $line->amount, 2) : '' }}</td>
                                                    <td>{{ $line->direction === 'CREDIT' ? number_format((float) $line->amount, 2) : '' }}</td>
                                                    <td>{{ $line->memo }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </article>
                            @endforeach
                        </section>

                        {{-- TIMELINE --}}
                        <section class="escrow-tab-panel" data-panel="timeline">
                            <h2>Transaction timeline</h2>
                            <ol class="escrow-timeline">
                                @foreach($transaction->events as $event)
                                    <li>
                                        <span class="escrow-timeline-dot"></span>
                                        <strong>{{ ucwords(strtolower(str_replace(['_', 'status '], [' ', ''], $event->type))) }}</strong>
                                        <p>{{ $event->description }}</p>
                                        <small>{{ $event->created_at->format('d M Y H:i') }}{{ $event->actor ? ' · '.$event->actor->name : '' }}</small>
                                    </li>
                                @endforeach
                            </ol>
                        </section>

                        {{-- MESSAGES --}}
                        <section class="escrow-tab-panel" data-panel="messages">
                            <h2>Messages</h2>
                            <div class="escrow-messages">
                                @forelse($transaction->messages as $message)
                                    <article class="escrow-message">
                                        <header><strong>{{ $message->user->name }}</strong><small>{{ $message->created_at->format('d M Y H:i') }}</small></header>
                                        <p>{{ $message->body }}</p>
                                    </article>
                                @empty
                                    <p class="escrow-empty">No messages yet.</p>
                                @endforelse
                            </div>
                            @if($isParty || auth()->user()->isStaff())
                                <form method="POST" action="{{ route('escrow.messages.store', $transaction) }}" class="escrow-message-form">
                                    @csrf
                                    <textarea name="body" rows="3" placeholder="Write a message to the parties..." required></textarea>
                                    <button type="submit" class="escrow-btn escrow-btn-primary">Send message</button>
                                </form>
                            @endif
                        </section>

                        {{-- EVIDENCE --}}
                        <section class="escrow-tab-panel" data-panel="evidence">
                            <h2>Evidence and attachments</h2>
                            <table class="escrow-table">
                                <thead><tr><th>File</th><th>Category</th><th>Uploaded by</th><th>Date</th></tr></thead>
                                <tbody>
                                    @forelse($transaction->attachments as $attachment)
                                        <tr>
                                            <td><a href="{{ route('escrow.evidence.download', [$transaction, $attachment]) }}">{{ $attachment->document_name }}</a> ({{ number_format($attachment->document_size / 1024, 1) }} KB)</td>
                                            <td>{{ $attachment->category }}</td>
                                            <td>{{ $attachment->uploader->name }}</td>
                                            <td>{{ $attachment->created_at->format('d M Y H:i') }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="escrow-empty">No evidence uploaded yet.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                            @if($isParty)
                                <form method="POST" action="{{ route('escrow.evidence.store', $transaction) }}" enctype="multipart/form-data" class="escrow-message-form">
                                    @csrf
                                    <select name="category">
                                        <option value="EVIDENCE">Evidence</option>
                                        <option value="DELIVERY">Delivery proof</option>
                                        <option value="AGREEMENT">Agreement document</option>
                                        <option value="OTHER">Other</option>
                                    </select>
                                    <input type="file" name="document" required>
                                    <input type="text" name="description" placeholder="Description (optional)">
                                    <button type="submit" class="escrow-btn escrow-btn-primary">Upload document</button>
                                </form>
                            @endif
                        </section>

                        {{-- DISPUTE --}}
                        <section class="escrow-tab-panel" data-panel="dispute">
                            <h2>Dispute information</h2>
                            @forelse($transaction->disputes as $dispute)
                                <article class="escrow-milestone-card">
                                    <header>
                                        <strong>Dispute #{{ $dispute->id }} — {{ $dispute->reason_code }}</strong>
                                        <span class="escrow-status escrow-status-disputed">{{ $dispute->status->value }}</span>
                                    </header>
                                    <p>{{ $dispute->explanation }}</p>
                                    <dl class="escrow-review-list">
                                        <div><dt>Opened by</dt><dd>{{ $dispute->opener->name }} on {{ $dispute->created_at->format('d M Y H:i') }}</dd></div>
                                        <div><dt>Assigned to</dt><dd>{{ $dispute->assignee?->name ?? 'Unassigned' }}</dd></div>
                                        <div><dt>Response deadline</dt><dd>{{ $dispute->response_deadline_at?->format('d M Y H:i') ?? '—' }}</dd></div>
                                        @if($dispute->resolution)<div><dt>Resolution</dt><dd>{{ $dispute->resolution }}</dd></div>@endif
                                    </dl>
                                    @if(!$dispute->isResolved())
                                        @if($isParty || auth()->user()->isStaff())
                                            <form method="POST" action="{{ route('escrow.disputes.respond', [$transaction, $dispute]) }}" class="escrow-inline-actions">
                                                @csrf
                                                <input type="text" name="response" placeholder="Your response" required>
                                                <button type="submit" class="escrow-btn escrow-btn-secondary">Respond</button>
                                            </form>
                                            <form method="POST" action="{{ route('escrow.disputes.evidence', [$transaction, $dispute]) }}" enctype="multipart/form-data" class="escrow-inline-actions">
                                                @csrf
                                                <input type="file" name="document" required>
                                                <input type="text" name="description" placeholder="Evidence description">
                                                <button type="submit" class="escrow-btn escrow-btn-secondary">Submit evidence</button>
                                            </form>
                                        @endif
                                        @if($canDecideDispute)
                                            <form method="POST" action="{{ route('escrow.disputes.decide', [$transaction, $dispute]) }}" class="escrow-decision-form">
                                                @csrf
                                                <select name="resolution">
                                                    <option value="RELEASE">Release funds to seller</option>
                                                    <option value="REFUND">Refund buyer</option>
                                                    <option value="SPLIT">Split settlement</option>
                                                </select>
                                                <input type="text" name="reason" placeholder="Decision reason (required)" required>
                                                <input type="text" name="split[{{ $transaction->parties->firstWhere('role', \App\Enums\PartyRole::SELLER)->user_id ?? 0 }}]" placeholder="Split amount to seller (for SPLIT)">
                                                <button type="submit" class="escrow-btn escrow-btn-primary">Record decision</button>
                                            </form>
                                        @endif
                                    @endif
                                </article>
                            @empty
                                <p class="escrow-empty">No disputes on this transaction.</p>
                            @endforelse

                            @if($canDispute)
                                <h3>Open a dispute</h3>
                                <form method="POST" action="{{ route('escrow.disputes.store', $transaction) }}" class="escrow-message-form">
                                    @csrf
                                    <select name="reason_code">
                                        <option value="SERVICE_NOT_DELIVERED">Service not delivered</option>
                                        <option value="QUALITY_DISPUTE">Quality dispute</option>
                                        <option value="WRONG_ITEM">Wrong item or scope</option>
                                        <option value="PARTIAL_DELIVERY">Partial delivery</option>
                                        <option value="OTHER">Other</option>
                                    </select>
                                    <textarea name="explanation" rows="3" placeholder="Explain the issue in detail" required></textarea>
                                    <button type="submit" class="escrow-btn escrow-btn-secondary">Open dispute</button>
                                </form>
                            @endif
                        </section>

                        {{-- AMENDMENTS --}}
                        <section class="escrow-tab-panel" data-panel="amendments">
                            <h2>Amendments</h2>
                            @forelse($transaction->amendments as $amendment)
                                <article class="escrow-milestone-card">
                                    <header>
                                        <strong>Amendment #{{ $amendment->id }}</strong>
                                        <span class="escrow-status escrow-status-{{ strtolower($amendment->status) }}">{{ $amendment->status }}</span>
                                    </header>
                                    <p>{{ $amendment->reason }}</p>
                                    <pre class="escrow-json">{{ json_encode($amendment->change_set, JSON_PRETTY_PRINT) }}</pre>
                                    @if($amendment->status === 'PENDING' && $isParty)
                                        <div class="escrow-inline-actions">
                                            <form method="POST" action="{{ route('escrow.amendments.approve', [$transaction, $amendment]) }}">
                                                @csrf
                                                <button type="submit" class="escrow-btn escrow-btn-primary">Approve</button>
                                            </form>
                                            <form method="POST" action="{{ route('escrow.amendments.reject', [$transaction, $amendment]) }}">
                                                @csrf
                                                <input type="text" name="reason" placeholder="Rejection reason" required>
                                                <button type="submit" class="escrow-btn escrow-btn-secondary">Reject</button>
                                            </form>
                                        </div>
                                    @endif
                                </article>
                            @empty
                                <p class="escrow-empty">No amendments requested.</p>
                            @endforelse

                            @if($isParty && !$transaction->status->isTerminal())
                                <h3>Request an amendment</h3>
                                <form method="POST" action="{{ route('escrow.amendments.store', $transaction) }}" class="escrow-message-form">
                                    @csrf
                                    <select name="field">
                                        <option value="amount">Transaction amount</option>
                                        <option value="description">Description</option>
                                        <option value="terms">Terms</option>
                                        <option value="funding_deadline_at">Funding deadline</option>
                                        <option value="delivery_deadline_at">Delivery deadline</option>
                                        <option value="release_condition">Release condition</option>
                                    </select>
                                    <input type="text" name="new_value" placeholder="Proposed new value" required>
                                    <input type="text" name="reason" placeholder="Why is this change needed?" required>
                                    <button type="submit" class="escrow-btn escrow-btn-secondary">Request amendment</button>
                                </form>
                            @endif
                        </section>
                    </div>

                    {{-- ACTION SIDEBAR --}}
                    <aside class="escrow-action-panel">
                        <h2>Actions</h2>

                        @if($transaction->status === \App\Enums\TransactionStatus::INVITATION_PENDING && $transaction->parties->firstWhere('user_id', auth()->id())?->status === \App\Enums\PartyStatus::INVITED)
                            <form method="POST" action="{{ route('escrow.accept', $transaction) }}">
                                @csrf
                                <label class="escrow-checkbox"><input type="checkbox" name="terms_accepted" value="1" required> I accept the agreement terms</label>
                                <button type="submit" class="escrow-btn escrow-btn-primary">Accept invitation</button>
                            </form>
                            <form method="POST" action="{{ route('escrow.decline', $transaction) }}">
                                @csrf
                                <input type="text" name="reason" placeholder="Reason (optional)">
                                <button type="submit" class="escrow-btn escrow-btn-secondary">Decline</button>
                            </form>
                        @endif

                        @if(in_array($transaction->status, [\App\Enums\TransactionStatus::AWAITING_FUNDING, \App\Enums\TransactionStatus::PAYMENT_PROCESSING], true) && $isPayer)
                            @php
                                $outstanding = bcsub((string) $transaction->amount, (string) $transaction->funded_amount, 2);
                                $mmAvailable = array_intersect(['mpesa', 'airtel', 'tigo'], \App\Services\Payments\ProviderManager::available());
                            @endphp
                            <h3>Fund escrow</h3>

                            <div class="escrow-fund-lane">
                                <h4>Airlipa Wallet</h4>
                                @if(strtoupper($transaction->currency) === 'TZS')
                                    <p class="escrow-fund-note">TZS {{ number_format((float) ($walletBalance ?? 0)) }} available in your Airlipa Wallet. Transfers are instant.</p>
                                    <form method="POST" action="{{ route('escrow.fund.wallet', $transaction) }}">
                                        @csrf
                                        <input type="number" name="amount" step="1" min="1" placeholder="Whole TZS (blank = full outstanding)" value="{{ $outstanding }}">
                                        <button type="submit" class="escrow-btn escrow-btn-primary">Transfer from wallet</button>
                                    </form>
                                @else
                                    <p class="escrow-fund-note">Wallet balances are held in TZS. Fund this {{ $transaction->currency }} escrow with mobile money or a bank transfer.</p>
                                @endif
                            </div>

                            <div class="escrow-fund-lane">
                                <h4>Mobile money</h4>
                                <form method="POST" action="{{ route('escrow.fund', $transaction) }}">
                                    @csrf
                                    <select name="provider_code">
                                        <option value="mpesa">M-Pesa</option>
                                        <option value="airtel">Airtel Money</option>
                                        <option value="tigo">Tigo Pesa</option>
                                    </select>
                                    <input type="tel" name="phone" pattern="[67][0-9]{8}" maxlength="9" placeholder="Mobile number (712345678)" value="{{ old('phone', $user->phone_number) }}">
                                    <input type="number" name="amount" step="0.01" min="1" placeholder="Amount (blank = full outstanding)" value="{{ $outstanding }}">
                                    <button type="submit" class="escrow-btn escrow-btn-primary">Pay with mobile money</button>
                                </form>
                                @if(count($mmAvailable) === 0)
                                    <p class="escrow-fund-note">No mobile-money gateway is configured in this environment yet. The payer number is sent to the provider only after it is enabled.</p>
                                @endif
                            </div>

                            <div class="escrow-fund-lane">
                                <h4>Bank transfer</h4>
                                <p class="escrow-fund-note">Get a transfer reference and pay from your bank. Escrow is funded once the bank credit is confirmed.</p>
                                <form method="POST" action="{{ route('escrow.fund.bank', $transaction) }}">
                                    @csrf
                                    <input type="number" name="amount" step="0.01" min="1" placeholder="Amount (blank = full outstanding)" value="{{ $outstanding }}">
                                    <button type="submit" class="escrow-btn escrow-btn-primary">Start bank transfer</button>
                                </form>
                            </div>

                            <details class="escrow-fund-lane">
                                <summary>Other payment gateways</summary>
                                <form method="POST" action="{{ route('escrow.fund', $transaction) }}">
                                    @csrf
                                    <select name="provider_code">
                                        @foreach(\App\Services\Payments\ProviderManager::available() as $code)
                                            <option value="{{ $code }}">{{ ucfirst($code) }}</option>
                                        @endforeach
                                    </select>
                                    <input type="number" name="amount" step="0.01" min="1" placeholder="Amount (blank = full outstanding)" value="{{ $outstanding }}">
                                    <button type="submit" class="escrow-btn escrow-btn-secondary">Initiate payment</button>
                                </form>
                            </details>
                        @endif

                        @if($canRelease)
                            <h3>Release funds</h3>
                            <form method="POST" action="{{ route('escrow.release', $transaction) }}">
                                @csrf
                                <select name="payee_user_id">
                                    @foreach($transaction->parties->whereIn('role', [\App\Enums\PartyRole::SELLER, \App\Enums\PartyRole::PROVIDER, \App\Enums\PartyRole::CONTRACTOR]) as $party)
                                        <option value="{{ $party->user_id }}">{{ $party->user->name }}</option>
                                    @endforeach
                                </select>
                                <input type="number" name="amount" step="0.01" min="0.01" max="{{ $transaction->availableAmount() }}" placeholder="Amount" required>
                                <input type="text" name="reason" placeholder="Reason (optional)">
                                <button type="submit" class="escrow-btn escrow-btn-primary">Release</button>
                            </form>
                        @endif

                        @if($canRefund)
                            <h3>Refund buyer</h3>
                            <form method="POST" action="{{ route('escrow.refund', $transaction) }}">
                                @csrf
                                <input type="number" name="amount" step="0.01" min="0.01" max="{{ $transaction->availableAmount() }}" placeholder="Amount" required>
                                <input type="text" name="reason" placeholder="Reason" required>
                                <button type="submit" class="escrow-btn escrow-btn-secondary">Refund</button>
                            </form>
                        @endif

                        @if($canHold)
                            <h3>Administrative</h3>
                            <form method="POST" action="{{ route('escrow.hold', $transaction) }}">
                                @csrf
                                <input type="text" name="reason" placeholder="Hold reason" required>
                                <button type="submit" class="escrow-btn escrow-btn-secondary">Place on hold</button>
                            </form>
                            @if($transaction->status === \App\Enums\TransactionStatus::ON_HOLD)
                                <form method="POST" action="{{ route('escrow.release-hold', $transaction) }}">
                                    @csrf
                                    <button type="submit" class="escrow-btn escrow-btn-primary">Lift hold</button>
                                </form>
                            @endif
                        @endif

                        @if($isParty && !$transaction->status->isTerminal() && $transaction->funded_amount == 0)
                            <h3>Cancel</h3>
                            <form method="POST" action="{{ route('escrow.cancel', $transaction) }}">
                                @csrf
                                <input type="text" name="reason" placeholder="Cancellation reason" required>
                                <button type="submit" class="escrow-btn escrow-btn-secondary">Cancel transaction</button>
                            </form>
                        @endif

                        @if($transaction->activeDispute)
                            <div class="escrow-alert escrow-alert-error">
                                <strong>Dispute active</strong>
                                <p>Fund movement is frozen until dispute #{{ $transaction->activeDispute->id }} is resolved.</p>
                            </div>
                        @endif

                        @if($transaction->riskAssessments->contains(fn ($r) => $r->status === 'REVIEW'))
                            <div class="escrow-alert">
                                <strong>Risk review pending</strong>
                                <p>A compliance officer must clear the risk assessment before funds can move.</p>
                            </div>
                        @endif
                    </aside>
                </div>
            </main>
        </div>
    </div>

    @php
        $shareMessage = 'Airlipa escrow contract "'.$transaction->title.'" ('.$transaction->reference.') — '
            .$transaction->currency.' '.number_format((float) $transaction->amount, 2)
            .' ('.$transaction->status->label().'). Review the contract:';
    @endphp
    <div class="escrow-share-overlay" id="contract-share-root" hidden
         data-store-url="{{ route('escrow.share.store', $transaction) }}"
         data-revoke-url="{{ route('escrow.share.revoke', $transaction) }}"
         data-share-url="{{ $activeShare?->shareUrl() }}"
         data-auto-open="{{ session('share_url') ? '1' : '0' }}"
         data-message="{{ $shareMessage }}"
         data-title="{{ $transaction->title }}">
        <div class="escrow-share-modal" role="dialog" aria-modal="true" aria-labelledby="escrow-share-title">
            <header>
                <h2 id="escrow-share-title">Share the contract link</h2>
                <button type="button" class="escrow-share-close" data-share-close aria-label="Close">&times;</button>
            </header>

            <p class="escrow-share-note">
                Anyone with this link can view a read-only summary of this contract.
                They cannot move funds or change anything. You can revoke the link at any time.
            </p>

            <div class="escrow-share-link-row">
                <input type="text" id="share-link-input" readonly value="{{ $activeShare?->shareUrl() }}" placeholder="Generating link..." aria-label="Share link">
                <button type="button" class="escrow-btn escrow-btn-primary" id="share-copy-btn">Copy link</button>
            </div>
            <p class="escrow-share-status" id="share-status" role="status"></p>

            <div class="escrow-share-channels">
                <a class="escrow-share-channel escrow-share-whatsapp" id="share-whatsapp" href="#" target="_blank" rel="noopener">
                    <svg viewBox="0 0 24 24"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                    WhatsApp
                </a>
                <a class="escrow-share-channel escrow-share-sms" id="share-sms" href="#">
                    <svg viewBox="0 0 24 24"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                    SMS
                </a>
                <a class="escrow-share-channel escrow-share-email" id="share-email" href="#">
                    <svg viewBox="0 0 24 24"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 6-10 7L2 6"/></svg>
                    Email
                </a>
                <button type="button" class="escrow-share-channel escrow-share-qr" id="share-qr-btn">
                    <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><path d="M14 14h3v3h-3zM18 18h3v3h-3z"/></svg>
                    QR code
                </button>
            </div>

            <div class="escrow-share-qr-panel" id="share-qr-panel" hidden>
                <div id="share-qr-code"></div>
                <p>Scan with a phone camera to open the contract.</p>
            </div>

            <h3>Message preview</h3>
            <p class="escrow-share-message" id="share-message-preview"></p>

            <footer>
                <form method="POST" action="{{ route('escrow.share.revoke', $transaction) }}" id="share-revoke-form">
                    @csrf
                    <button type="submit" class="escrow-btn escrow-btn-secondary" id="share-revoke-btn">Revoke link</button>
                </form>
            </footer>
        </div>
    </div>

    <script>
        (function () {
            const tabs = Array.from(document.querySelectorAll('.escrow-tab'));
            const panels = Array.from(document.querySelectorAll('.escrow-tab-panel'));
            tabs.forEach((tab) => tab.addEventListener('click', () => {
                tabs.forEach((t) => t.classList.toggle('active', t === tab));
                panels.forEach((p) => p.classList.toggle('active', p.dataset.panel === tab.dataset.tab));
            }));
        })();
    </script>
@endsection
