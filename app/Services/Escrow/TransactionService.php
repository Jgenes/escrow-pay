<?php

declare(strict_types=1);

namespace App\Services\Escrow;

use App\Enums\PartyRole;
use App\Enums\PartyStatus;
use App\Enums\TransactionStatus;
use App\Models\Escrow\EscrowTransaction;
use App\Models\Escrow\TransactionAgreement;
use App\Models\Escrow\TransactionAmendment;
use App\Models\Escrow\TransactionMilestone;
use App\Models\Escrow\TransactionParty;
use App\Models\Escrow\TransactionTemplate;
use App\Models\User;
use App\Notifications\TransactionInvitation;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Transaction creation engine: industry templates, parties,
 * agreements, invitations and amendments.
 */
class TransactionService
{
    public function __construct(
        private readonly TransactionLifecycle $lifecycle,
        private readonly AuditLogger $audit,
        private readonly RiskEngine $risk,
    ) {}

    /**
     * @param array{
     *     industry: string,
     *     template_code?: ?string,
     *     transaction_type?: string,
     *     title: string,
     *     description?: ?string,
     *     terms?: ?array,
     *     amount: string|float|int,
     *     currency?: string,
     *     release_condition?: string,
     *     allow_partial_release?: bool,
     *     allow_partial_funding?: bool,
     *     allow_auto_release?: bool,
     *     delivery_deadline_at?: ?string,
     *     funding_deadline_at?: ?string,
     *     payer_user_id: int,
     *     payees: list<array{user_id?: ?int, invitation_email?: ?string, role?: string, distribution_share?: string|float|int}>,
     *     milestones?: list<array{amount: string|float|int, name: string, description?: ?string, due_date?: ?string, acceptance_criteria?: ?string, deliverables?: list<string>}>
     * } $data
     */
    public function create(array $data, User $creator): EscrowTransaction
    {
        $this->assertCurrency((string) ($data['currency'] ?? config('escrow.default_currency')));

        $amount = number_format((float) $data['amount'], 2, '.', '');
        if (bccomp($amount, '0', 2) <= 0) {
            throw new DomainException('Transaction amount must be greater than zero.');
        }

        $template = null;
        if (! empty($data['template_code'])) {
            $template = TransactionTemplate::query()->where('code', $data['template_code'])->firstOrFail();
        }

        $milestones = $data['milestones'] ?? [];
        $milestoneTotal = '0.00';
        foreach ($milestones as $milestone) {
            $milestoneTotal = bcadd($milestoneTotal, number_format((float) $milestone['amount'], 2, '.', ''), 2);
        }
        if ($milestones !== [] && bccomp($milestoneTotal, $amount, 2) !== 0) {
            throw new DomainException('Milestone amounts must add up to the transaction amount.');
        }

        $payees = $data['payees'] ?? [];
        if ($payees === []) {
            throw new DomainException('A transaction requires at least one receiving party.');
        }

        $shareTotal = '0.00';
        foreach ($payees as $payee) {
            $shareTotal = bcadd($shareTotal, number_format((float) ($payee['distribution_share'] ?? 0), 4, '.', ''), 4);
        }
        if (count($payees) > 1 && bccomp($shareTotal, '100', 4) !== 0) {
            throw new DomainException('Distribution shares across receiving parties must total exactly 100%.');
        }

        return DB::transaction(function () use ($data, $creator, $template, $amount, $milestones, $payees) {
            $currency = strtoupper((string) ($data['currency'] ?? config('escrow.default_currency')));

            $transaction = EscrowTransaction::query()->create([
                'reference' => $this->nextReference(),
                'template_id' => $template?->id,
                'industry' => $data['industry'],
                'transaction_type' => $data['transaction_type'] ?? $template?->transaction_type ?? 'SERVICE',
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'terms' => $data['terms'] ?? null,
                'amount' => $amount,
                'currency' => $currency,
                'created_by' => $creator->id,
                'status' => TransactionStatus::DRAFT,
                'release_condition' => $data['release_condition'] ?? 'BUYER_CONFIRMATION',
                'allow_partial_release' => (bool) ($data['allow_partial_release'] ?? true),
                'allow_partial_funding' => (bool) ($data['allow_partial_funding'] ?? false),
                'allow_auto_release' => (bool) ($data['allow_auto_release'] ?? false),
                'distribution' => array_map(fn ($p) => [
                    'user_id' => $p['user_id'] ?? null,
                    'share' => (string) ($p['distribution_share'] ?? '100'),
                ], $payees),
                'funding_deadline_at' => $data['funding_deadline_at'] ?? now()->addDays((int) config('escrow.deadlines.funding_days')),
                'delivery_deadline_at' => $data['delivery_deadline_at'] ?? now()->addDays((int) config('escrow.deadlines.delivery_days')),
                'metadata' => ['created_via' => $data['created_via'] ?? 'web'],
            ]);

            TransactionParty::query()->create([
                'escrow_transaction_id' => $transaction->id,
                'user_id' => (int) $data['payer_user_id'],
                'role' => PartyRole::BUYER,
                'status' => PartyStatus::ACCEPTED,
                'invited_at' => now(),
                'responded_at' => now(),
                'distribution_share' => null,
            ]);

            foreach ($payees as $payee) {
                TransactionParty::query()->create([
                    'escrow_transaction_id' => $transaction->id,
                    'user_id' => $payee['user_id'] ?? null,
                    'role' => PartyRole::SELLER,
                    'status' => PartyStatus::INVITED,
                    'invitation_email' => $payee['invitation_email'] ?? null,
                    'invited_at' => now(),
                    'distribution_share' => $payee['distribution_share'] ?? (count($payees) === 1 ? '100' : null),
                ]);
            }

            foreach ($milestones as $index => $milestone) {
                $created = TransactionMilestone::query()->create([
                    'escrow_transaction_id' => $transaction->id,
                    'sequence' => $index + 1,
                    'name' => $milestone['name'],
                    'description' => $milestone['description'] ?? null,
                    'amount' => number_format((float) $milestone['amount'], 2, '.', ''),
                    'currency' => $currency,
                    'due_date' => $milestone['due_date'] ?? null,
                    'acceptance_criteria' => $milestone['acceptance_criteria'] ?? null,
                ]);

                foreach ($milestone['deliverables'] ?? [] as $deliverable) {
                    $created->deliverables()->create(['name' => $deliverable]);
                }
            }

            TransactionAgreement::query()->create([
                'escrow_transaction_id' => $transaction->id,
                'version' => 1,
                'content' => [
                    'title' => $data['title'],
                    'description' => $data['description'] ?? null,
                    'terms' => $data['terms'] ?? null,
                    'amount' => $amount,
                    'currency' => $currency,
                    'release_condition' => $transaction->release_condition,
                    'milestones' => array_map(fn ($m) => ['name' => $m['name'], 'amount' => number_format((float) $m['amount'], 2, '.', '')], $milestones),
                ],
                'created_by' => $creator->id,
            ]);

            $this->lifecycle->recordEvent($transaction, 'TRANSACTION_CREATED', 'Transaction created by '.$creator->name.'.', $creator);

            $this->risk->assessTransaction($transaction);

            return $transaction->load(['parties.user', 'milestones']);
        });
    }

    /**
     * Publish the transaction and invite all pending parties.
     */
    public function sendInvitations(EscrowTransaction $transaction, User $actor): EscrowTransaction
    {
        if ($transaction->status !== TransactionStatus::DRAFT) {
            throw new DomainException('Only draft transactions can send invitations.');
        }

        $transaction = $this->lifecycle->transition(
            $transaction,
            TransactionStatus::INVITATION_PENDING,
            $actor,
            'Invitations sent to transaction parties.',
        );

        foreach ($transaction->parties()->whereNotNull('user_id')->with('user')->get() as $party) {
            if ((int) $party->user_id !== (int) $actor->id) {
                try {
                    $party->user?->notify(new TransactionInvitation($transaction));
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Invitation notification failed.', [
                        'transaction_id' => $transaction->id,
                        'user_id' => $party->user_id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        return $transaction;
    }

    /**
     * A party accepts the invitation. When every required party has
     * accepted, the transaction becomes ACCEPTED and immediately opens
     * for funding.
     */
    public function accept(EscrowTransaction $transaction, User $actor, bool $acceptTerms = true): EscrowTransaction
    {
        $party = $transaction->parties()->where('user_id', $actor->id)->first();
        if ($party === null) {
            throw new DomainException('You are not a party to this transaction.');
        }
        if ($party->status === PartyStatus::ACCEPTED) {
            return $transaction;
        }

        return DB::transaction(function () use ($transaction, $actor, $party, $acceptTerms) {
            $party->update(['status' => PartyStatus::ACCEPTED, 'responded_at' => now()]);

            $this->lifecycle->recordEvent($transaction, 'PARTY_ACCEPTED', $actor->name.' accepted the agreement.', $actor, [
                'party_id' => $party->id,
                'terms_accepted' => $acceptTerms,
            ]);

            $this->audit->log('escrow.party.accepted', $transaction, null, ['party_id' => $party->id], null, $actor);

            $pending = $transaction->parties()->where('status', PartyStatus::INVITED->value)->count();
            $transaction->refresh();

            if ($pending === 0 && $transaction->status === TransactionStatus::INVITATION_PENDING) {
                $transaction = $this->lifecycle->transition($transaction, TransactionStatus::ACCEPTED, $actor, 'All parties accepted the agreement.');
                $transaction = $this->lifecycle->transition($transaction, TransactionStatus::AWAITING_FUNDING, $actor, 'Transaction is open for funding.');
            }

            return $transaction->refresh();
        });
    }

    public function decline(EscrowTransaction $transaction, User $actor, ?string $reason = null): EscrowTransaction
    {
        $party = $transaction->parties()->where('user_id', $actor->id)->firstOrFail();
        $party->update(['status' => PartyStatus::DECLINED, 'responded_at' => now()]);

        $this->lifecycle->recordEvent($transaction, 'PARTY_DECLINED', $actor->name.' declined the invitation.', $actor, ['reason' => $reason]);

        return $this->lifecycle->transition($transaction, TransactionStatus::CANCELLED, $actor, $reason ?? 'A party declined the invitation.');
    }

    /**
     * Request a modification to the agreement. Material changes require
     * approval from a party on the opposing side (or platform staff).
     */
    public function requestAmendment(EscrowTransaction $transaction, User $actor, array $changeSet, string $reason): TransactionAmendment
    {
        if ($transaction->status->isTerminal()) {
            throw new DomainException('A closed transaction cannot be amended.');
        }

        $amendment = TransactionAmendment::query()->create([
            'escrow_transaction_id' => $transaction->id,
            'requested_by' => $actor->id,
            'change_set' => $changeSet,
            'reason' => $reason,
            'status' => 'PENDING',
        ]);

        $this->lifecycle->recordEvent($transaction, 'AMENDMENT_REQUESTED', $actor->name.' requested an amendment: '.$reason, $actor, ['change_set' => $changeSet]);
        $this->audit->log('escrow.amendment.requested', $amendment, null, ['change_set' => $changeSet], $reason, $actor);

        return $amendment;
    }

    public function approveAmendment(TransactionAmendment $amendment, User $actor): TransactionAmendment
    {
        $transaction = $amendment->transaction;

        if ($amendment->status !== 'PENDING') {
            throw new DomainException('This amendment has already been decided.');
        }

        $requester = $amendment->requester;
        $actorIsRequester = (int) $requester->id === (int) $actor->id;
        if ($actorIsRequester && ! $actor->isStaff()) {
            throw new DomainException('An amendment must be approved by the opposing party.');
        }

        return DB::transaction(function () use ($amendment, $actor, $transaction) {
            $amendment->update(['status' => 'APPROVED', 'approved_by' => $actor->id, 'approved_at' => now()]);

            $changes = $amendment->change_set;
            $fillable = ['amount', 'description', 'terms', 'funding_deadline_at', 'delivery_deadline_at', 'release_condition'];

            $dirty = array_intersect_key($changes, array_flip($fillable));
            if (isset($changes['amount']) && bccomp((string) $transaction->funded_amount, '0', 2) > 0) {
                throw new DomainException('The transaction amount cannot change after funding. Use milestones or amendments supported by the funded amount.');
            }
            if (isset($changes['amount'])) {
                $changes['amount'] = number_format((float) $changes['amount'], 2, '.', '');
                $dirty['amount'] = $changes['amount'];
            }
            $transaction->forceFill($dirty)->save();

            $transaction->agreements()->create([
                'version' => ((int) $transaction->agreements()->max('version')) + 1,
                'content' => array_merge((array) $transaction->agreements()->latest('version')->first()?->content, $changes),
                'created_by' => $actor->id,
            ]);

            $this->lifecycle->recordEvent($transaction, 'AMENDMENT_APPROVED', $actor->name.' approved amendment #'.$amendment->id.'.', $actor, ['change_set' => $changes]);
            $this->audit->log('escrow.amendment.approved', $amendment, null, ['change_set' => $changes], $amendment->reason, $actor);

            return $amendment->refresh();
        });
    }

    public function rejectAmendment(TransactionAmendment $amendment, User $actor, string $reason): TransactionAmendment
    {
        if ($amendment->status !== 'PENDING') {
            throw new DomainException('This amendment has already been decided.');
        }

        $amendment->update(['status' => 'REJECTED', 'rejected_by' => $actor->id, 'rejected_at' => now()]);

        $this->lifecycle->recordEvent($amendment->transaction, 'AMENDMENT_REJECTED', $actor->name.' rejected amendment #'.$amendment->id.': '.$reason, $actor);
        $this->audit->log('escrow.amendment.rejected', $amendment, null, null, $reason, $actor);

        return $amendment;
    }

    private function assertCurrency(string $currency): void
    {
        if (! array_key_exists(strtoupper($currency), (array) config('escrow.currencies'))) {
            throw new DomainException('Currency '.$currency.' is not configured for this platform.');
        }
    }

    private function nextReference(): string
    {
        do {
            $reference = sprintf('%s-%s-%s', config('escrow.reference_prefix'), now()->format('Ymd'), Str::upper(Str::random(6)));
        } while (EscrowTransaction::query()->where('reference', $reference)->exists());

        return $reference;
    }
}
