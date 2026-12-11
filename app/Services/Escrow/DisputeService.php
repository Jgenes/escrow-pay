<?php

declare(strict_types=1);

namespace App\Services\Escrow;

use App\Enums\DisputeStatus;
use App\Enums\TransactionStatus;
use App\Models\Escrow\DisputeEvidence;
use App\Models\Escrow\EscrowTransaction;
use App\Models\Escrow\TransactionDispute;
use App\Models\User;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Dispute lifecycle: opening freezes fund movement, evidence flows
 * through the parties, and every decision is reasoned, attributed and
 * audited. Resolutions can release, refund or split the disputed funds.
 */
class DisputeService
{
    public function __construct(
        private readonly TransactionLifecycle $lifecycle,
        private readonly AuditLogger $audit,
        private readonly ReleaseService $releases,
        private readonly RefundService $refunds,
    ) {}

    public function open(EscrowTransaction $transaction, User $actor, string $reasonCode, string $explanation): TransactionDispute
    {
        if (! $transaction->status->isFunded()) {
            throw new DomainException('Only funded transactions can be disputed.');
        }

        if ($transaction->activeDispute()->exists()) {
            throw new DomainException('This transaction already has an active dispute.');
        }

        $isParty = $transaction->parties()->where('user_id', $actor->id)->exists();
        if (! $isParty && ! $actor->hasEscrowAbility('escrow.disputes.manage')) {
            throw new DomainException('Only transaction parties can open a dispute.');
        }

        return DB::transaction(function () use ($transaction, $actor, $reasonCode, $explanation) {
            $dispute = TransactionDispute::query()->create([
                'escrow_transaction_id' => $transaction->id,
                'opened_by' => $actor->id,
                'reason_code' => $reasonCode,
                'explanation' => $explanation,
                'status' => DisputeStatus::OPEN,
                'response_deadline_at' => now()->addHours((int) config('escrow.deadlines.dispute_response_hours')),
            ]);

            $this->lifecycle->transition($transaction, TransactionStatus::DISPUTED, $actor, 'Dispute opened: '.$reasonCode, [
                'dispute_id' => $dispute->id,
            ]);

            $this->audit->log('escrow.dispute.opened', $dispute, null, ['reason_code' => $reasonCode], $explanation, $actor);

            return $dispute;
        });
    }

    public function respond(TransactionDispute $dispute, User $actor, string $response): TransactionDispute
    {
        if ($dispute->isResolved()) {
            throw new DomainException('This dispute is already resolved.');
        }

        $this->lifecycle->recordEvent($dispute->transaction, 'DISPUTE_RESPONSE', $actor->name.' responded to dispute #'.$dispute->id.'.', $actor, ['response' => $response]);
        $this->audit->log('escrow.dispute.responded', $dispute, null, ['response' => $response], null, $actor);

        return $dispute;
    }

    public function submitEvidence(TransactionDispute $dispute, User $actor, UploadedFile $file, ?string $description = null): DisputeEvidence
    {
        if ($dispute->isResolved()) {
            throw new DomainException('This dispute is already resolved.');
        }


        if ($file->getSize() > (int) config('escrow.uploads.max_kilobytes') * 1024) {
            throw new DomainException('Evidence file exceeds the maximum allowed size.');
        }

        if (! in_array(strtolower($file->getClientOriginalExtension()), (array) config('escrow.uploads.allowed_mimes'), true)) {
            throw new DomainException('This file type is not accepted as evidence.');
        }

        $path = $file->storeAs(
            config('escrow.uploads.directory').'/disputes/'.$dispute->id,
            now()->getTimestampMs().'-'.$file->getClientOriginalName(),
            config('escrow.uploads.disk'),
        );

        $evidence = DisputeEvidence::query()->create([
            'transaction_dispute_id' => $dispute->id,
            'submitted_by' => $actor->id,
            'description' => $description,
            'document_path' => $path,
            'document_name' => $file->getClientOriginalName(),
            'document_mime' => $file->getMimeType() ?: 'application/octet-stream',
            'document_size' => (int) $file->getSize(),
        ]);

        if ($dispute->status === DisputeStatus::OPEN) {
            $dispute->update(['status' => DisputeStatus::EVIDENCE_REQUESTED]);
        }

        $this->lifecycle->recordEvent($dispute->transaction, 'DISPUTE_EVIDENCE', $actor->name.' submitted evidence for dispute #'.$dispute->id.'.', $actor);
        $this->audit->log('escrow.dispute.evidence', $evidence, null, null, null, $actor);

        return $evidence;
    }

    public function assign(TransactionDispute $dispute, User $officer, User $actor): TransactionDispute
    {
        if (! $actor->hasEscrowAbility('escrow.disputes.manage')) {
            throw new DomainException('Not authorized to assign disputes.');
        }

        $dispute->update(['assigned_to' => $officer->id, 'status' => DisputeStatus::UNDER_REVIEW]);

        $this->lifecycle->recordEvent($dispute->transaction, 'DISPUTE_ASSIGNED', 'Dispute #'.$dispute->id.' assigned to '.$officer->name.'.', $actor);
        $this->audit->log('escrow.dispute.assigned', $dispute, null, ['officer_id' => $officer->id], null, $actor);

        return $dispute;
    }

    public function escalate(TransactionDispute $dispute, User $actor, string $reason): TransactionDispute
    {
        $dispute->update(['status' => DisputeStatus::ESCALATED]);

        $this->lifecycle->recordEvent($dispute->transaction, 'DISPUTE_ESCALATED', 'Dispute #'.$dispute->id.' escalated: '.$reason, $actor);
        $this->audit->log('escrow.dispute.escalated', $dispute, null, null, $reason, $actor);

        return $dispute;
    }

    public function withdraw(TransactionDispute $dispute, User $actor, string $reason): TransactionDispute
    {
        if ((int) $dispute->opened_by !== (int) $actor->id && ! $actor->hasEscrowAbility('escrow.disputes.manage')) {
            throw new DomainException('Only the dispute opener or a dispute officer can withdraw a dispute.');
        }

        if ($dispute->isResolved()) {
            throw new DomainException('This dispute is already resolved.');
        }

        return DB::transaction(function () use ($dispute, $actor, $reason) {
            $dispute->update(['status' => DisputeStatus::WITHDRAWN, 'resolved_by' => $actor->id, 'resolved_at' => now(), 'resolution' => $reason]);

            $this->lifecycle->transition($dispute->transaction->refresh(), TransactionStatus::IN_PROGRESS, $actor, 'Dispute withdrawn: '.$reason);

            $this->audit->log('escrow.dispute.withdrawn', $dispute, null, null, $reason, $actor);

            return $dispute;
        });
    }

    /**
     * Decide a dispute. The decision must carry a reason, a responsible
     * officer and produces audited financial movement.
     *
     * @param 'RELEASE'|'REFUND'|'SPLIT' $resolution
     * @param array<string, string> $split optional payee user id => amount map for SPLIT
     */
    public function decide(TransactionDispute $dispute, User $officer, string $resolution, string $reason, array $split = []): TransactionDispute
    {
        if (! $officer->hasEscrowAbility('escrow.disputes.decide')) {
            throw new DomainException('Only an authorized dispute officer can decide a dispute.');
        }

        if ($dispute->isResolved()) {
            throw new DomainException('This dispute is already resolved.');
        }

        return DB::transaction(function () use ($dispute, $officer, $resolution, $reason, $split) {
            $transaction = $dispute->transaction()->lockForUpdate()->first();

            match ($resolution) {
                'RELEASE' => $this->resolveRelease($transaction, $dispute, $officer, $reason),
                'REFUND' => $this->resolveRefund($transaction, $dispute, $officer, $reason),
                'SPLIT' => $this->resolveSplit($transaction, $dispute, $officer, $reason, $split),
                default => throw new DomainException('Unknown dispute resolution type.'),
            };

            $dispute->update([
                'status' => match ($resolution) {
                    'RELEASE' => DisputeStatus::RESOLVED_RELEASE,
                    'REFUND' => DisputeStatus::RESOLVED_REFUND,
                    'SPLIT' => DisputeStatus::RESOLVED_SPLIT,
                },
                'resolution' => $reason,
                'resolution_split' => $resolution === 'SPLIT' ? $split : null,
                'resolved_by' => $officer->id,
                'resolved_at' => now(),
            ]);

            $this->audit->log('escrow.dispute.resolved', $dispute, null, ['resolution' => $resolution], $reason, $officer);

            return $dispute->refresh();
        });
    }

    private function resolveRelease(EscrowTransaction $transaction, TransactionDispute $dispute, User $officer, string $reason): void
    {
        $available = $transaction->availableAmount();
        if (bccomp($available, '0', 2) <= 0) {
            throw new DomainException('No funds remain available to release.');
        }

        foreach ($transaction->parties()->whereIn('role', ['SELLER', 'PROVIDER', 'CONTRACTOR'])->get() as $payee) {
            $share = $this->shareFor($transaction, $payee->user_id, $available);
            if (bccomp($share, '0', 2) > 0) {
                $this->releases->release($transaction, $share, (int) $payee->user_id, $officer, null, 'Dispute resolution: '.$reason, 'dispute-'.$dispute->id.'-release-'.$payee->id, 'dispute_resolution');
            }
        }
    }

    private function resolveRefund(EscrowTransaction $transaction, TransactionDispute $dispute, User $officer, string $reason): void
    {
        $available = $transaction->availableAmount();
        if (bccomp($available, '0', 2) <= 0) {
            throw new DomainException('No funds remain available to refund.');
        }

        $this->refunds->refund($transaction, $available, $officer, 'Dispute resolution: '.$reason, 'dispute-'.$dispute->id.'-refund', 'dispute_resolution');
    }

    /**
     * @param array<string, string> $split
     */
    private function resolveSplit(EscrowTransaction $transaction, TransactionDispute $dispute, User $officer, string $reason, array $split): void
    {
        if ($split === []) {
            throw new DomainException('A split resolution requires an explicit distribution.');
        }

        $available = $transaction->availableAmount();
        $total = '0.00';
        foreach ($split as $amount) {
            $total = bcadd($total, number_format((float) $amount, 2, '.', ''), 2);
        }

        if (bccomp($total, $available, 2) !== 0) {
            throw new DomainException(sprintf('Split amounts (%s) must equal the available escrow balance (%s).', $total, $available));
        }

        foreach ($split as $userId => $amount) {
            $amount = number_format((float) $amount, 2, '.', '');
            if (bccomp($amount, '0', 2) <= 0) {
                continue;
            }

            $isPayee = $transaction->parties()->where('user_id', (int) $userId)->whereIn('role', ['SELLER', 'PROVIDER', 'CONTRACTOR'])->exists();
            if ($isPayee) {
                $this->releases->release($transaction, $amount, (int) $userId, $officer, null, 'Dispute split: '.$reason, 'dispute-'.$dispute->id.'-split-release-'.$userId, 'dispute_resolution');
            } else {
                $this->refunds->refund($transaction, $amount, $officer, 'Dispute split: '.$reason, 'dispute-'.$dispute->id.'-split-refund-'.$userId, 'dispute_resolution');
            }
        }
    }

    private function shareFor(EscrowTransaction $transaction, int $userId, string $available): string
    {
        $payees = $transaction->parties()->whereIn('role', ['SELLER', 'PROVIDER', 'CONTRACTOR'])->get();
        if ($payees->count() === 1) {
            return $available;
        }

        $party = $payees->firstWhere('user_id', $userId);
        $share = (string) ($party?->distribution_share ?? '0');

        return bcmul($available, bcdiv($share, '100', 6), 2);
    }
}
