<?php

declare(strict_types=1);

namespace App\Services\Escrow;

use App\Enums\FundingStatus;
use App\Enums\JournalEntryType;
use App\Enums\ReleaseStatus;
use App\Enums\TransactionStatus;
use App\Models\Escrow\EscrowRefund;
use App\Models\Escrow\EscrowTransaction;
use App\Models\User;
use App\Services\DemoTransferService;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Refund engine. Refunds return escrow obligations to the paying party
 * through the original provider rails (payment clearing). Same locking,
 * idempotency and authorization discipline as releases.
 */
class RefundService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly TransactionLifecycle $lifecycle,
        private readonly AuditLogger $audit,
        private readonly ReleaseService $releases,
        private readonly DemoTransferService $wallet,
    ) {}

    /**
     * @param 'manual'|'dispute_resolution' $source
     */
    public function refund(
        EscrowTransaction $transaction,
        string $amount,
        User $actor,
        ?string $reason = null,
        ?string $idempotencyKey = null,
        string $source = 'manual',
    ): EscrowRefund {
        $idempotencyKey = $idempotencyKey ?? 'refund-'.$transaction->reference.'-'.now()->getTimestampMs().'-'.random_int(1000, 9999);

        $existing = EscrowRefund::query()->where('idempotency_key', $idempotencyKey)->first();
        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($transaction, $amount, $actor, $reason, $idempotencyKey, $source) {
            $transaction = EscrowTransaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();
            $amount = number_format((float) $amount, 2, '.', '');

            if (! $transaction->status->isFunded()) {
                throw new DomainException('Only funded transactions can be refunded ('.$transaction->status->value.').');
            }

            if ($transaction->status === TransactionStatus::ON_HOLD) {
                throw new DomainException('Funds are on hold; the hold must be lifted before a refund.');
            }

            if ($transaction->activeDispute()->exists() && $source !== 'dispute_resolution') {
                throw new DomainException('An active dispute blocks refunds outside the dispute process.');
            }

            if (bccomp($amount, '0', 2) <= 0) {
                throw new DomainException('Refund amount must be greater than zero.');
            }

            $available = $transaction->availableAmount();
            if (bccomp($amount, $available, 2) > 0) {
                throw new DomainException('Refund amount '.$amount.' exceeds the available escrow balance of '.$available.'.');
            }

            if ($source === 'dispute_resolution') {
                if (! $actor->hasEscrowAbility('escrow.disputes.decide')) {
                    throw new DomainException('Only a dispute officer may refund funds as part of a dispute resolution.');
                }
            } else {
                $isPayerParty = $transaction->parties()->where('user_id', $actor->id)->whereIn('role', ['BUYER', 'CLIENT'])->exists();
                $canApprove = $actor->hasEscrowAbility('escrow.refund.approve');

                // A paying party may withdraw their own funds before delivery
                // work is submitted; afterwards only finance/dispute roles.
                $workStarted = in_array($transaction->status, [
                    TransactionStatus::EVIDENCE_SUBMITTED,
                    TransactionStatus::UNDER_REVIEW,
                    TransactionStatus::RELEASE_PENDING,
                ], true);

                if (! $canApprove && ! ($isPayerParty && ! $workStarted && ! $actor->isStaff())) {
                    if (! $isPayerParty) {
                        throw new DomainException('Not authorized to refund funds for this transaction.');
                    }
                    if ($workStarted) {
                        throw new DomainException('Deliverables are under review. Refunds at this stage require a dispute or an authorized finance admin.');
                    }
                }
            }

            $payerParty = $transaction->parties()->whereIn('role', ['BUYER', 'CLIENT'])->orderBy('id')->firstOrFail();

            $refund = EscrowRefund::query()->create([
                'escrow_transaction_id' => $transaction->id,
                'payer_user_id' => $payerParty->user_id,
                'amount' => $amount,
                'currency' => $transaction->currency,
                'status' => ReleaseStatus::COMPLETED,
                'idempotency_key' => $idempotencyKey,
                'refunded_by' => $actor->id,
                'reason' => $reason,
                'completed_at' => now(),
            ]);

            // Return the money along the original funding rails: wallet
            // portions go back to the Airlipa Wallet, the rest through
            // provider payment clearing.
            $routing = $this->routeRefundSources($transaction, $amount);

            $lines = [
                ['purpose' => 'ESCROW_LIABILITY', 'direction' => 'DEBIT', 'amount' => $amount, 'memo' => 'Refund for '.$transaction->reference],
            ];
            if (bccomp($routing['wallet'], '0', 2) > 0) {
                $lines[] = ['purpose' => 'WALLET_LIABILITY', 'direction' => 'CREDIT', 'amount' => $routing['wallet'], 'memo' => 'Returned to payer Airlipa Wallet'];
            }
            if (bccomp($routing['provider'], '0', 2) > 0) {
                $lines[] = ['purpose' => 'PAYMENT_CLEARING', 'direction' => 'CREDIT', 'amount' => $routing['provider'], 'memo' => 'Funds returned to payer via original provider'];
            }

            $entry = $this->ledger->post(
                $lines,
                JournalEntryType::REFUND,
                $transaction,
                'Refund '.$refund->id.' for '.$transaction->reference,
                'refund-je-'.$refund->id,
                $actor,
            );

            $refund->update(['journal_entry_id' => $entry->id]);

            if (bccomp($routing['wallet'], '0', 2) > 0) {
                $this->wallet->creditEscrowRefund(
                    User::query()->findOrFail((int) $refund->payer_user_id),
                    (int) $routing['wallet'],
                    'REFUND-'.$refund->id,
                );
            }

            $transaction->forceFill([
                'refunded_amount' => bcadd((string) $transaction->refunded_amount, $amount, 2),
            ])->save();

            $this->lifecycle->recordEvent($transaction, 'FUNDS_REFUNDED', sprintf('%s %s refunded%s.', $transaction->currency, $amount, $reason ? ' - '.$reason : ''), $actor, [
                'refund_id' => $refund->id,
                'source' => $source,
            ]);

            $this->audit->log('escrow.refund.completed', $refund, null, ['amount' => $amount], $reason, $actor);

            $this->releases->applyPostFinancialStatus($transaction->refresh(), $actor, 'refund');

            return $refund;
        });
    }

    /**
     * Split a refund across the original funding rails. Ledger balances
     * are the source of truth for what each rail still holds (they shrink
     * as earlier refunds return money). Airlipa Wallet portions settle in
     * whole TZS; any sub-unit remainder returns through provider rails.
     *
     * @return array{wallet: string, provider: string}
     */
    private function routeRefundSources(EscrowTransaction $transaction, string $amount): array
    {
        $walletHeld = $this->ledger->balance('WALLET_LIABILITY', $transaction->currency, $transaction);
        if (bccomp($walletHeld, '0', 2) < 0) {
            $walletHeld = '0.00';
        }
        $providerHeld = $this->ledger->balance('PAYMENT_CLEARING', $transaction->currency, $transaction);

        $walletPart = number_format(floor((float) min($amount, $walletHeld)), 2, '.', '');
        $providerPart = bcsub($amount, $walletPart, 2);

        if (bccomp($providerPart, $providerHeld, 2) > 0) {
            throw new DomainException(
                'This refund cannot be returned to the Airlipa Wallet in whole TZS and exceeds the provider-funded balance.',
            );
        }

        return ['wallet' => $walletPart, 'provider' => $providerPart];
    }

}
