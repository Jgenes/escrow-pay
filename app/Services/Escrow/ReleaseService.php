<?php

declare(strict_types=1);

namespace App\Services\Escrow;

use App\Enums\JournalEntryType;
use App\Enums\ReleaseStatus;
use App\Enums\TransactionStatus;
use App\Models\Escrow\EscrowRelease;
use App\Models\Escrow\EscrowTransaction;
use App\Models\Escrow\TransactionFee;
use App\Models\Escrow\TransactionMilestone;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Fund release engine. Releases are authorized on the backend only,
 * guarded by release conditions, disputes, holds, risk restrictions,
 * available balances and database locking. Idempotency keys make
 * retried/submitted duplicates harmless.
 */
class ReleaseService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly FeeService $fees,
        private readonly TransactionLifecycle $lifecycle,
        private readonly AuditLogger $audit,
        private readonly StateMachine $stateMachine,
    ) {}

    /**
     * @param 'manual'|'auto'|'dispute_resolution'|'admin_override' $source
     */
    public function release(
        EscrowTransaction $transaction,
        string $amount,
        int $payeeUserId,
        User $actor,
        ?int $milestoneId = null,
        ?string $reason = null,
        ?string $idempotencyKey = null,
        string $source = 'manual',
    ): EscrowRelease {
        $idempotencyKey = $idempotencyKey ?? 'release-'.$transaction->reference.'-'.now()->getTimestampMs().'-'.random_int(1000, 9999);

        $existing = EscrowRelease::query()->where('idempotency_key', $idempotencyKey)->first();
        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($transaction, $amount, $payeeUserId, $actor, $milestoneId, $reason, $idempotencyKey, $source) {
            $transaction = EscrowTransaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();
            $amount = number_format((float) $amount, 2, '.', '');

            $this->assertReleaseAllowed($transaction, $amount, $source, $actor, $milestoneId);

            $milestone = null;
            if ($milestoneId !== null) {
                $milestone = TransactionMilestone::query()
                    ->where('escrow_transaction_id', $transaction->id)
                    ->whereKey($milestoneId)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! in_array($milestone->status, [\App\Enums\MilestoneStatus::APPROVED, \App\Enums\MilestoneStatus::RELEASED], true)) {
                    throw new DomainException('Milestone payments require an approved milestone.');
                }
                if (bccomp($amount, $milestone->releasableAmount(), 2) > 0) {
                    throw new DomainException('Amount exceeds the milestone releasable balance.');
                }
            }

            $this->assertReleaseAuthorization($transaction, $actor, $source);

            $feeBreakdown = $this->fees->computePlatformFee($amount, $transaction->currency);

            $release = EscrowRelease::query()->create([
                'escrow_transaction_id' => $transaction->id,
                'transaction_milestone_id' => $milestone?->id,
                'payee_user_id' => $payeeUserId,
                'amount' => $amount,
                'fee_amount' => $feeBreakdown['fee'],
                'currency' => $transaction->currency,
                'status' => ReleaseStatus::COMPLETED,
                'idempotency_key' => $idempotencyKey,
                'released_by' => $actor->id,
                'reason' => $reason,
                'completed_at' => now(),
            ]);

            $entry = $this->ledger->post(
                [
                    ['purpose' => 'ESCROW_LIABILITY', 'direction' => 'DEBIT', 'amount' => $amount, 'memo' => 'Release for '.$transaction->reference],
                    ['purpose' => 'SELLER_PAYABLE', 'direction' => 'CREDIT', 'amount' => $feeBreakdown['net'], 'memo' => 'Payable to party user #'.$payeeUserId, 'party_type' => User::class, 'party_id' => $payeeUserId],
                    ...(bccomp($feeBreakdown['fee'], '0', 2) > 0
                        ? [['purpose' => 'PLATFORM_REVENUE', 'direction' => 'CREDIT', 'amount' => $feeBreakdown['fee'], 'memo' => 'Platform fee '.$feeBreakdown['basis_points'].'bps']]
                        : []),
                ],
                JournalEntryType::RELEASE,
                $transaction,
                'Fund release '.$release->id.' for '.$transaction->reference,
                'release-je-'.$release->id,
                $actor,
            );

            $release->update(['journal_entry_id' => $entry->id]);

            if (bccomp($feeBreakdown['fee'], '0', 2) > 0) {
                TransactionFee::query()->create([
                    'escrow_transaction_id' => $transaction->id,
                    'escrow_release_id' => $release->id,
                    'type' => 'PLATFORM',
                    'basis_points' => $feeBreakdown['basis_points'],
                    'amount' => $feeBreakdown['fee'],
                    'currency' => $transaction->currency,
                ]);
            }

            $transaction->forceFill([
                'released_amount' => bcadd((string) $transaction->released_amount, $amount, 2),
                'fee_amount' => bcadd((string) $transaction->fee_amount, $feeBreakdown['fee'], 2),
            ])->save();

            if ($milestone !== null) {
                $milestone->forceFill([
                    'released_amount' => bcadd((string) $milestone->released_amount, $amount, 2),
                ])->save();

                if (bccomp($milestone->releasableAmount(), '0', 2) <= 0) {
                    $milestone->update(['status' => \App\Enums\MilestoneStatus::RELEASED, 'released_at' => now()]);
                }
            }

            $this->lifecycle->recordEvent($transaction, 'FUNDS_RELEASED', sprintf('%s %s released to user #%d%s.', $transaction->currency, $amount, $payeeUserId, $reason ? ' - '.$reason : ''), $actor, [
                'release_id' => $release->id,
                'milestone_id' => $milestone?->id,
                'fee' => $feeBreakdown['fee'],
                'source' => $source,
            ]);

            $this->audit->log('escrow.release.completed', $release, null, [
                'amount' => $amount,
                'fee' => $feeBreakdown['fee'],
                'payee_user_id' => $payeeUserId,
            ], $reason, $actor);

            $this->applyPostFinancialStatus($transaction->refresh(), $actor, 'release');

            return $release;
        });
    }

    /**
     * Post-release/refund lifecycle routing. The ledger is the source of
     * truth for balances; status merely reflects business progress.
     */
    public function applyPostFinancialStatus(EscrowTransaction $transaction, ?User $actor, string $operation): void
    {
        $available = $transaction->availableAmount();
        $target = null;

        if (bccomp($available, '0', 2) <= 0) {
            $target = bccomp((string) $transaction->released_amount, '0', 2) > 0
                ? TransactionStatus::COMPLETED
                : TransactionStatus::REFUNDED;
        } else {
            $target = $operation === 'release'
                ? TransactionStatus::PARTIALLY_RELEASED
                : TransactionStatus::PARTIALLY_REFUNDED;
        }

        if ($target === $transaction->status) {
            return;
        }

        if ($this->stateMachine->canTransition($transaction->status, $target)) {
            $this->lifecycle->transition($transaction, $target, $actor, sprintf('Funds settled after %s.', $operation));

            return;
        }

        // Route through at most one intermediate hop that the map allows.
        foreach ([TransactionStatus::RELEASE_PENDING, TransactionStatus::REFUND_PENDING, TransactionStatus::PARTIALLY_REFUNDED, TransactionStatus::IN_PROGRESS] as $hop) {
            if ($hop === $target) {
                continue;
            }
            if ($this->stateMachine->canTransition($transaction->status, $hop) && $this->stateMachine->canTransition($hop, $target)) {
                $transaction = $this->lifecycle->transition($transaction, $hop, $actor, sprintf('Settlement routing after %s.', $operation));
                $this->lifecycle->transition($transaction, $target, $actor, sprintf('Funds settled after %s.', $operation));

                return;
            }
        }

        $this->lifecycle->recordEvent($transaction, 'SETTLEMENT_NOTE', sprintf('Funds settled after %s; lifecycle status remains %s.', $operation, $transaction->status->value), $actor);
    }

    private function assertReleaseAllowed(EscrowTransaction $transaction, string $amount, string $source, User $actor, ?int $milestoneId): void
    {
        if (! $transaction->status->isFunded() || in_array($transaction->status, [TransactionStatus::REFUNDED, TransactionStatus::EXPIRED, TransactionStatus::CANCELLED], true)) {
            throw new DomainException('This transaction is not in a releasable state ('.$transaction->status->value.').');
        }

        if ($transaction->status === TransactionStatus::ON_HOLD) {
            throw new DomainException('Funds are on hold and cannot be released. The hold must be lifted first.');
        }

        if ($transaction->activeDispute()->exists() && $source !== 'dispute_resolution') {
            throw new DomainException('An active dispute blocks fund releases.');
        }

        if ($source === 'auto') {
            if (! $transaction->allow_auto_release) {
                throw new DomainException('Automatic release is not permitted for this transaction.');
            }
            if ($transaction->review_period_ends_at !== null && $transaction->review_period_ends_at->isFuture()) {
                throw new DomainException('The review period has not expired yet.');
            }
        }

        $blockedRisk = $transaction->riskAssessments()
            ->where('status', 'REVIEW')
            ->whereIn('level', ['HIGH', 'CRITICAL'])
            ->exists();

        if ($blockedRisk && in_array($source, ['manual', 'auto'], true)) {
            throw new DomainException('This transaction has an unresolved risk review. A compliance officer must clear it before funds move.');
        }

        if (bccomp($amount, '0', 2) <= 0) {
            throw new DomainException('Release amount must be greater than zero.');
        }

        $available = $transaction->availableAmount();
        if (bccomp($amount, $available, 2) > 0) {
            throw new DomainException('Release amount '.$amount.' exceeds the available escrow balance of '.$available.'.');
        }
    }

    private function assertReleaseAuthorization(EscrowTransaction $transaction, User $actor, string $source): void
    {
        if ($source === 'dispute_resolution') {
            if (! $actor->hasEscrowAbility('escrow.disputes.decide')) {
                throw new DomainException('Only a dispute officer may move funds as part of a dispute resolution.');
            }

            return;
        }

        $isPayerParty = $transaction->parties()
            ->where('user_id', $actor->id)
            ->whereIn('role', ['BUYER', 'CLIENT'])
            ->exists();

        $canApproveRelease = $actor->hasEscrowAbility('escrow.release.approve');

        switch ($transaction->release_condition) {
            case 'ADMIN_DECISION':
                if (! $canApproveRelease) {
                    throw new DomainException('This transaction releases only by an authorized administrator decision.');
                }
                break;
            case 'REVIEW_PERIOD_EXPIRY':
                if ($source !== 'auto' && ! $canApproveRelease && ! $isPayerParty) {
                    throw new DomainException('Not authorized to release funds for this transaction.');
                }
                break;
            default: // BUYER_CONFIRMATION, CLIENT_APPROVAL, MILESTONE_COMPLETION, VERIFIED_DELIVERY
                if (! $isPayerParty && ! $canApproveRelease) {
                    throw new DomainException('Only the paying party or an authorized finance admin may release funds.');
                }
        }
    }
}
