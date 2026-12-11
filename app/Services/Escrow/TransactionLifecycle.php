<?php

declare(strict_types=1);

namespace App\Services\Escrow;

use App\Enums\TransactionStatus;
use App\Models\Escrow\EscrowTransaction;
use App\Models\Escrow\TransactionEvent;
use App\Models\User;
use App\Notifications\TransactionStatusChanged;
use Illuminate\Support\Facades\DB;

/**
 * Applies validated state transitions with full side effects:
 * timeline event, audit record, notifications. All persistence of the
 * status change happens inside one database transaction.
 */
class TransactionLifecycle
{
    public function __construct(
        private readonly StateMachine $stateMachine,
        private readonly AuditLogger $audit,
    ) {}

    public function transition(
        EscrowTransaction $transaction,
        TransactionStatus $to,
        ?User $actor = null,
        ?string $reason = null,
        array $payload = [],
    ): EscrowTransaction {
        $this->stateMachine->assertTransition($transaction, $to, $actor);

        return DB::transaction(function () use ($transaction, $to, $actor, $reason, $payload) {
            $from = $transaction->status;

            $transaction->forceFill([
                'status' => $to,
                'previous_status' => $to === TransactionStatus::ON_HOLD ? $from->value : $transaction->previous_status,
                'on_hold_by' => $to === TransactionStatus::ON_HOLD ? $actor?->id : null,
                'on_hold_reason' => $to === TransactionStatus::ON_HOLD ? $reason : null,
                'funded_at' => $to === TransactionStatus::FUNDED && $transaction->funded_at === null ? now() : $transaction->funded_at,
                'completed_at' => in_array($to, [TransactionStatus::COMPLETED, TransactionStatus::REFUNDED, TransactionStatus::CANCELLED, TransactionStatus::EXPIRED], true) ? now() : $transaction->completed_at,
                'cancelled_at' => $to === TransactionStatus::CANCELLED ? now() : $transaction->cancelled_at,
            ])->save();

            TransactionEvent::query()->create([
                'escrow_transaction_id' => $transaction->id,
                'type' => 'STATUS_'.$to->value,
                'actor_id' => $actor?->id,
                'description' => $reason ?? sprintf('Status changed from %s to %s.', $from->value, $to->value),
                'payload' => array_merge(['from' => $from->value, 'to' => $to->value], $payload),
                'created_at' => now(),
            ]);

            $this->audit->log(
                'escrow.transaction.status.'.$to->value,
                $transaction,
                ['status' => $from->value],
                ['status' => $to->value],
                $reason,
                $actor,
            );

            foreach ($transaction->parties()->with('user')->get() as $party) {
                if ($party->user !== null && (int) $party->user->id !== (int) $actor?->id) {
                    try {
                        $party->user->notify(new TransactionStatusChanged($transaction, $from, $to, $reason));
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning('Status-change notification failed.', [
                            'transaction_id' => $transaction->id,
                            'user_id' => $party->user->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            }

            return $transaction->refresh();
        });
    }

    public function recordEvent(EscrowTransaction $transaction, string $type, string $description, ?User $actor = null, array $payload = []): TransactionEvent
    {
        return TransactionEvent::query()->create([
            'escrow_transaction_id' => $transaction->id,
            'type' => $type,
            'actor_id' => $actor?->id,
            'description' => $description,
            'payload' => $payload,
            'created_at' => now(),
        ]);
    }
}
