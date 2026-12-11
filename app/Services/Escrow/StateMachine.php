<?php

declare(strict_types=1);

namespace App\Services\Escrow;

use App\Enums\PlatformRole;
use App\Enums\TransactionStatus;
use App\Models\Escrow\EscrowTransaction;
use App\Models\User;
use DomainException;

/**
 * Pure lifecycle transition authority for escrow transactions.
 *
 * Every status change in the system must pass through this map.
 * Frontends never decide transitions; services call assertTransition()
 * and the lifecycle service persists the change inside a DB transaction.
 */
class StateMachine
{
    /**
     * @var array<string, list<string>>
     */
    private const TRANSITIONS = [
        'DRAFT' => ['INVITATION_PENDING', 'CANCELLED'],
        'INVITATION_PENDING' => ['ACCEPTED', 'CANCELLED', 'EXPIRED'],
        'ACCEPTED' => ['AWAITING_FUNDING', 'CANCELLED', 'ON_HOLD'],
        'AWAITING_FUNDING' => ['PAYMENT_PROCESSING', 'CANCELLED', 'EXPIRED', 'ON_HOLD'],
        'PAYMENT_PROCESSING' => ['AWAITING_FUNDING', 'FUNDED', 'CANCELLED', 'EXPIRED', 'ON_HOLD'],
        'FUNDED' => ['IN_PROGRESS', 'RELEASE_PENDING', 'REFUND_PENDING', 'DISPUTED', 'ON_HOLD'],
        'IN_PROGRESS' => ['EVIDENCE_SUBMITTED', 'PARTIALLY_RELEASED', 'RELEASE_PENDING', 'REFUND_PENDING', 'DISPUTED', 'ON_HOLD', 'COMPLETED'],
        'EVIDENCE_SUBMITTED' => ['UNDER_REVIEW', 'REVISION_REQUESTED', 'PARTIALLY_RELEASED', 'DISPUTED', 'ON_HOLD'],
        'UNDER_REVIEW' => ['REVISION_REQUESTED', 'RELEASE_PENDING', 'PARTIALLY_RELEASED', 'DISPUTED', 'ON_HOLD'],
        'REVISION_REQUESTED' => ['EVIDENCE_SUBMITTED', 'UNDER_REVIEW', 'PARTIALLY_RELEASED', 'DISPUTED', 'REFUND_PENDING', 'ON_HOLD'],
        'PARTIALLY_RELEASED' => ['IN_PROGRESS', 'EVIDENCE_SUBMITTED', 'UNDER_REVIEW', 'RELEASE_PENDING', 'COMPLETED', 'DISPUTED', 'REFUND_PENDING', 'PARTIALLY_REFUNDED', 'ON_HOLD'],
        'RELEASE_PENDING' => ['COMPLETED', 'PARTIALLY_RELEASED', 'DISPUTED', 'ON_HOLD'],
        'COMPLETED' => ['REFUND_PENDING', 'DISPUTED'],
        'DISPUTED' => ['UNDER_REVIEW', 'IN_PROGRESS', 'RELEASE_PENDING', 'PARTIALLY_RELEASED', 'REFUND_PENDING', 'PARTIALLY_REFUNDED', 'ON_HOLD'],
        'REFUND_PENDING' => ['REFUNDED', 'PARTIALLY_REFUNDED', 'DISPUTED', 'ON_HOLD'],
        'PARTIALLY_REFUNDED' => ['REFUND_PENDING', 'REFUNDED', 'DISPUTED', 'ON_HOLD', 'COMPLETED'],
        'REFUNDED' => [],
        'CANCELLED' => [],
        'EXPIRED' => [],
        'ON_HOLD' => ['ACCEPTED', 'AWAITING_FUNDING', 'PAYMENT_PROCESSING', 'FUNDED', 'IN_PROGRESS', 'EVIDENCE_SUBMITTED', 'UNDER_REVIEW', 'PARTIALLY_RELEASED', 'RELEASE_PENDING', 'REFUND_PENDING', 'DISPUTED', 'CANCELLED'],
    ];

    /**
     * Transitions that only platform staff may perform.
     *
     * @var array<string, list<string>>
     */
    private const STAFF_ONLY = [
        'ON_HOLD' => ['COMPLIANCE_OFFICER', 'SUPER_ADMIN', 'DISPUTE_OFFICER'],
    ];

    /**
     * @return array<string, list<string>>
     */
    public static function map(): array
    {
        return self::TRANSITIONS;
    }

    /**
     * @return list<string>
     */
    public function allowedNext(TransactionStatus $from): array
    {
        return self::TRANSITIONS[$from->value] ?? [];
    }

    public function canTransition(TransactionStatus $from, TransactionStatus $to): bool
    {
        return in_array($to->value, self::TRANSITIONS[$from->value] ?? [], true);
    }

    /**
     * @throws DomainException when the transition is not permitted
     */
    public function assertTransition(EscrowTransaction $transaction, TransactionStatus $to, ?User $actor = null): void
    {
        $from = $transaction->status;

        if (! $this->canTransition($from, $to)) {
            throw new DomainException(sprintf(
                'Invalid transaction transition %s -> %s for %s.',
                $from->value,
                $to->value,
                $transaction->reference,
            ));
        }

        if ($to === $from) {
            throw new DomainException('Transaction is already in status '.$to->value.'.');
        }

        if ($actor !== null) {
            $this->assertActorMayPerform($transaction, $to, $actor);
        }
    }

    private function assertActorMayPerform(EscrowTransaction $transaction, TransactionStatus $to, User $actor): void
    {
        $staffOnly = self::STAFF_ONLY[$to->value] ?? null;

        if ($staffOnly !== null) {
            if (! in_array($actor->role->value, $staffOnly, true)) {
                throw new DomainException(sprintf(
                    'Transition to %s requires platform authorization.',
                    $to->value,
                ));
            }

            return;
        }

        $isParty = $transaction->parties()->where('user_id', $actor->id)->exists()
            || (int) $transaction->created_by === (int) $actor->id;

        if (! $isParty && ! $actor->role->isStaff()) {
            throw new DomainException('Only transaction parties or platform staff may change the transaction state.');
        }

        // Funded money may never be "cancelled" away: refunds must follow the
        // refund lifecycle so the ledger always shows where funds went.
        if ($to === TransactionStatus::CANCELLED && $transaction->status->isFunded()
            && bccomp((string) $transaction->funded_amount, '0', 2) > 0) {
            throw new DomainException('A funded transaction cannot be cancelled. Use the refund lifecycle.');
        }
    }
}
