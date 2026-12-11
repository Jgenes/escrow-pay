<?php

declare(strict_types=1);

namespace App\Services\Escrow;

use App\Enums\TransactionStatus;
use App\Models\Escrow\EscrowTransaction;
use App\Models\Escrow\WorkflowExecution;
use App\Models\Escrow\WorkflowRule;
use App\Models\User;
use App\Notifications\TransactionStatusChanged;
use Illuminate\Support\Facades\DB;

/**
 * Configurable workflow engine. Drives deadlines, expirations,
 * reminders and permitted automatic actions. Irreversible financial
 * operations (auto release) only run when the transaction explicitly
 * opted in and no dispute, hold or risk restriction is active.
 */
class WorkflowEngine
{
    public function __construct(
        private readonly TransactionLifecycle $lifecycle,
        private readonly ReleaseService $releases,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Entry point for the scheduled command. Iterates active rules.
     */
    public function processDue(?User $systemActor = null): int
    {
        $ran = 0;

        foreach (WorkflowRule::query()->where('is_active', true)->get() as $rule) {
            $ran += match ($rule->trigger_type) {
                'INVITATION_EXPIRED' => $this->expireInvitations($rule, $systemActor),
                'FUNDING_DEADLINE_PASSED' => $this->expireUnfunded($rule, $systemActor),
                'REVIEW_PERIOD_EXPIRED' => $this->autoReleaseAfterReview($rule, $systemActor),
                'DEADLINE_REMINDER' => $this->sendReminders($rule),
                'DISPUTE_RESPONSE_DEADLINE' => $this->escalateStaleDisputes($rule, $systemActor),
                default => 0,
            };
        }

        return $ran;
    }

    private function expireInvitations(WorkflowRule $rule, ?User $actor): int
    {
        $count = 0;

        $transactions = EscrowTransaction::query()
            ->where('status', TransactionStatus::INVITATION_PENDING)
            ->whereNotNull('invitation_deadline_at')
            ->where('invitation_deadline_at', '<=', now())
            ->get();

        foreach ($transactions as $transaction) {
            if ($this->alreadyExecuted($rule, $transaction)) {
                continue;
            }

            DB::transaction(function () use ($rule, $transaction, $actor, &$count) {
                $this->lifecycle->transition($transaction, TransactionStatus::EXPIRED, $actor, 'Invitation deadline passed without acceptance.');
                $this->logExecution($rule, $transaction, 'SUCCESS', ['action' => 'expired']);
                $count++;
            });
        }

        return $count;
    }

    private function expireUnfunded(WorkflowRule $rule, ?User $actor): int
    {
        $count = 0;

        $transactions = EscrowTransaction::query()
            ->whereIn('status', [TransactionStatus::AWAITING_FUNDING->value, TransactionStatus::PAYMENT_PROCESSING->value])
            ->whereNotNull('funding_deadline_at')
            ->where('funding_deadline_at', '<=', now())
            ->get();

        foreach ($transactions as $transaction) {
            if ($this->alreadyExecuted($rule, $transaction)) {
                continue;
            }

            DB::transaction(function () use ($rule, $transaction, $actor, &$count) {
                if (bccomp((string) $transaction->funded_amount, '0', 2) > 0) {
                    // Partially funded: never auto-expire money already held.
                    $this->lifecycle->transition($transaction, TransactionStatus::ON_HOLD, $actor, 'Funding deadline passed with partial funding. Manual review required.');
                    $this->logExecution($rule, $transaction, 'SUCCESS', ['action' => 'on_hold']);
                } else {
                    $this->lifecycle->transition($transaction, TransactionStatus::EXPIRED, $actor, 'Funding deadline passed without payment.');
                    $this->logExecution($rule, $transaction, 'SUCCESS', ['action' => 'expired']);
                }
                $count++;
            });
        }

        return $count;
    }

    private function autoReleaseAfterReview(WorkflowRule $rule, ?User $actor): int
    {
        if (! (bool) config('escrow.release.allow_auto_release_after_review')) {
            return 0;
        }

        $count = 0;

        $transactions = EscrowTransaction::query()
            ->whereIn('status', [
                TransactionStatus::IN_PROGRESS->value,
                TransactionStatus::UNDER_REVIEW->value,
                TransactionStatus::PARTIALLY_RELEASED->value,
                TransactionStatus::EVIDENCE_SUBMITTED->value,
            ])
            ->where('allow_auto_release', true)
            ->whereNotNull('review_period_ends_at')
            ->where('review_period_ends_at', '<=', now())
            ->get();

        foreach ($transactions as $transaction) {
            if ($this->alreadyExecuted($rule, $transaction)) {
                continue;
            }

            // Automatic release must never bypass dispute, hold or risk.
            if ($transaction->status === TransactionStatus::ON_HOLD
                || $transaction->activeDispute()->exists()
                || $transaction->riskAssessments()->where('status', 'REVIEW')->exists()) {
                $this->logExecution($rule, $transaction, 'SKIPPED', ['reason' => 'dispute/hold/risk restriction active']);
                continue;
            }

            DB::transaction(function () use ($rule, $transaction, $actor, &$count) {
                $available = $transaction->availableAmount();
                if (bccomp($available, '0', 2) > 0) {
                    foreach ($transaction->parties()->whereIn('role', ['SELLER', 'PROVIDER', 'CONTRACTOR'])->get() as $payee) {
                        $share = $transaction->parties()->whereIn('role', ['SELLER', 'PROVIDER', 'CONTRACTOR'])->count() === 1
                            ? $available
                            : bcmul($available, bcdiv((string) ($payee->distribution_share ?? '100'), '100', 6), 2);

                        if (bccomp($share, '0', 2) > 0) {
                            $this->releases->release($transaction, $share, (int) $payee->user_id, $actor ?? User::query()->firstOrFail(), null, 'Automatic release after review period expiry', 'auto-release-'.$transaction->id.'-'.$payee->id, 'auto');
                        }
                    }
                }
                $this->logExecution($rule, $transaction->refresh(), 'SUCCESS', ['action' => 'auto_release', 'amount' => $available]);
                $count++;
            });
        }

        return $count;
    }

    private function sendReminders(WorkflowRule $rule): int
    {
        $count = 0;

        $transactions = EscrowTransaction::query()
            ->whereIn('status', [TransactionStatus::AWAITING_FUNDING->value, TransactionStatus::PAYMENT_PROCESSING->value, TransactionStatus::IN_PROGRESS->value])
            ->whereNotNull('delivery_deadline_at')
            ->whereBetween('delivery_deadline_at', [now(), now()->addDay()])
            ->get();

        foreach ($transactions as $transaction) {
            foreach ($transaction->parties()->with('user')->get() as $party) {
                try {
                    $party->user?->notify(new TransactionStatusChanged(
                        $transaction,
                        $transaction->status,
                        $transaction->status,
                        'Deadline reminder: '.($transaction->status === TransactionStatus::IN_PROGRESS ? 'delivery' : 'funding').' deadline is within 24 hours.',
                    ));
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Deadline reminder notification failed.', [
                        'transaction_id' => $transaction->id,
                        'user_id' => $party->user_id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
            $this->logExecution($rule, $transaction, 'SUCCESS', ['action' => 'reminder_sent']);
            $count++;
        }

        return $count;
    }

    private function escalateStaleDisputes(WorkflowRule $rule, ?User $actor): int
    {
        $count = 0;

        $disputes = \App\Models\Escrow\TransactionDispute::query()
            ->whereIn('status', ['OPEN', 'EVIDENCE_REQUESTED'])
            ->whereNotNull('response_deadline_at')
            ->where('response_deadline_at', '<=', now())
            ->get();

        foreach ($disputes as $dispute) {
            if ($this->alreadyExecuted($rule, $dispute->transaction)) {
                continue;
            }

            $dispute->update(['status' => \App\Enums\DisputeStatus::ESCALATED]);
            $this->lifecycle->recordEvent($dispute->transaction, 'DISPUTE_ESCALATED', 'Dispute response deadline passed; dispute escalated automatically.', $actor);
            $this->logExecution($rule, $dispute->transaction, 'SUCCESS', ['action' => 'dispute_escalated', 'dispute_id' => $dispute->id]);
            $count++;
        }

        return $count;
    }

    private function alreadyExecuted(WorkflowRule $rule, EscrowTransaction $transaction): bool
    {
        return WorkflowExecution::query()
            ->where('workflow_rule_id', $rule->id)
            ->where('escrow_transaction_id', $transaction->id)
            ->exists();
    }

    private function logExecution(WorkflowRule $rule, EscrowTransaction $transaction, string $status, array $context): void
    {
        WorkflowExecution::query()->create([
            'workflow_rule_id' => $rule->id,
            'escrow_transaction_id' => $transaction->id,
            'status' => $status,
            'context' => $context,
            'executed_at' => now(),
        ]);
    }
}
