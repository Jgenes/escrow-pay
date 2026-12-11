<?php

declare(strict_types=1);

namespace App\Services\Escrow;

use App\Enums\MilestoneStatus;
use App\Enums\TransactionStatus;
use App\Models\Escrow\EscrowTransaction;
use App\Models\Escrow\TransactionAttachment;
use App\Models\Escrow\TransactionMilestone;
use App\Models\User;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Milestone deliverables and evidence. Milestones are approved and
 * released independently; evidence is stored with validated files and
 * full attribution.
 */
class MilestoneService
{
    public function __construct(
        private readonly TransactionLifecycle $lifecycle,
        private readonly AuditLogger $audit,
    ) {}

    public function submit(TransactionMilestone $milestone, User $actor, array $files = [], ?string $note = null): TransactionMilestone
    {
        if (! in_array($milestone->status, [MilestoneStatus::PENDING, MilestoneStatus::IN_PROGRESS, MilestoneStatus::REVISION_REQUESTED], true)) {
            throw new DomainException('This milestone cannot be submitted in its current state.');
        }

        $isPayee = $milestone->transaction->parties()->where('user_id', $actor->id)->whereIn('role', ['SELLER', 'PROVIDER', 'CONTRACTOR'])->exists();
        if (! $isPayee && ! $actor->isStaff()) {
            throw new DomainException('Only the delivering party can submit milestone work.');
        }

        return DB::transaction(function () use ($milestone, $actor, $files, $note) {
            $milestone->update([
                'status' => MilestoneStatus::SUBMITTED,
                'submitted_at' => now(),
            ]);

            foreach ($files as $file) {
                $this->storeEvidence($milestone, $actor, $file);
            }

            $transaction = $milestone->transaction;
            if (in_array($transaction->status, [TransactionStatus::IN_PROGRESS, TransactionStatus::REVISION_REQUESTED, TransactionStatus::PARTIALLY_RELEASED], true)) {
                $this->lifecycle->transition($transaction, TransactionStatus::EVIDENCE_SUBMITTED, $actor, 'Milestone "'.$milestone->name.'" submitted for review.', [
                    'milestone_id' => $milestone->id,
                ]);
            } else {
                $this->lifecycle->recordEvent($transaction, 'MILESTONE_SUBMITTED', 'Milestone "'.$milestone->name.'" submitted for review.', $actor, ['milestone_id' => $milestone->id, 'note' => $note]);
            }

            $this->audit->log('escrow.milestone.submitted', $milestone, null, ['note' => $note], null, $actor);

            return $milestone->refresh();
        });
    }

    public function approve(TransactionMilestone $milestone, User $actor, ?string $note = null): TransactionMilestone
    {
        if (! in_array($milestone->status, [MilestoneStatus::SUBMITTED, MilestoneStatus::UNDER_REVIEW], true)) {
            throw new DomainException('Only submitted milestones can be approved.');
        }

        $isPayer = $milestone->transaction->parties()->where('user_id', $actor->id)->whereIn('role', ['BUYER', 'CLIENT'])->exists();
        if (! $isPayer && ! $actor->hasEscrowAbility('escrow.release.approve')) {
            throw new DomainException('Only the paying party or an authorized admin can approve milestone work.');
        }

        return DB::transaction(function () use ($milestone, $actor, $note) {
            $milestone->update(['status' => MilestoneStatus::APPROVED, 'approved_at' => now()]);

            $transaction = $milestone->transaction;
            $this->lifecycle->recordEvent($transaction, 'MILESTONE_APPROVED', 'Milestone "'.$milestone->name.'" approved.', $actor, ['milestone_id' => $milestone->id, 'note' => $note]);

            $pending = $transaction->milestones()
                ->whereIn('status', [MilestoneStatus::PENDING, MilestoneStatus::IN_PROGRESS, MilestoneStatus::SUBMITTED, MilestoneStatus::UNDER_REVIEW, MilestoneStatus::REVISION_REQUESTED])
                ->count();

            if ($pending === 0 && in_array($transaction->status, [TransactionStatus::EVIDENCE_SUBMITTED, TransactionStatus::UNDER_REVIEW], true)) {
                $this->lifecycle->transition($transaction, TransactionStatus::RELEASE_PENDING, $actor, 'All milestone work approved and ready for release.');
            } elseif ($transaction->status === TransactionStatus::EVIDENCE_SUBMITTED) {
                $this->lifecycle->transition($transaction, TransactionStatus::UNDER_REVIEW, $actor, 'Milestone review in progress.');
            }

            $this->audit->log('escrow.milestone.approved', $milestone, null, null, $note, $actor);

            return $milestone->refresh();
        });
    }

    public function requestRevision(TransactionMilestone $milestone, User $actor, string $reason): TransactionMilestone
    {
        if (! in_array($milestone->status, [MilestoneStatus::SUBMITTED, MilestoneStatus::UNDER_REVIEW], true)) {
            throw new DomainException('Only submitted milestones can be sent back for revision.');
        }

        $isPayer = $milestone->transaction->parties()->where('user_id', $actor->id)->whereIn('role', ['BUYER', 'CLIENT'])->exists();
        if (! $isPayer && ! $actor->hasEscrowAbility('escrow.release.approve')) {
            throw new DomainException('Only the paying party or an authorized admin can request revisions.');
        }

        return DB::transaction(function () use ($milestone, $actor, $reason) {
            $milestone->update(['status' => MilestoneStatus::REVISION_REQUESTED]);

            $transaction = $milestone->transaction;
            if (in_array($transaction->status, [TransactionStatus::EVIDENCE_SUBMITTED, TransactionStatus::UNDER_REVIEW], true)) {
                $this->lifecycle->transition($transaction, TransactionStatus::REVISION_REQUESTED, $actor, 'Revision requested: '.$reason, ['milestone_id' => $milestone->id]);
            }

            $this->audit->log('escrow.milestone.revision_requested', $milestone, null, null, $reason, $actor);

            return $milestone->refresh();
        });
    }

    private function storeEvidence(TransactionMilestone $milestone, User $actor, UploadedFile $file): TransactionAttachment
    {
        if ($file->getSize() > (int) config('escrow.uploads.max_kilobytes') * 1024) {
            throw new DomainException('Evidence file exceeds the maximum allowed size.');
        }

        if (! in_array(strtolower($file->getClientOriginalExtension()), (array) config('escrow.uploads.allowed_mimes'), true)) {
            throw new DomainException('This file type is not accepted as evidence.');
        }

        $path = $file->storeAs(
            config('escrow.uploads.directory').'/milestones/'.$milestone->id,
            now()->getTimestampMs().'-'.$file->getClientOriginalName(),
            config('escrow.uploads.disk'),
        );

        return TransactionAttachment::query()->create([
            'escrow_transaction_id' => $milestone->escrow_transaction_id,
            'transaction_milestone_id' => $milestone->id,
            'uploaded_by' => $actor->id,
            'category' => 'EVIDENCE',
            'document_path' => $path,
            'document_name' => $file->getClientOriginalName(),
            'document_mime' => $file->getMimeType() ?: 'application/octet-stream',
            'document_size' => (int) $file->getSize(),
        ]);
    }
}
