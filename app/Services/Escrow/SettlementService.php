<?php

declare(strict_types=1);

namespace App\Services\Escrow;

use App\Enums\JournalEntryType;
use App\Models\Escrow\EscrowRelease;
use App\Models\Escrow\ReconciliationRecord;
use App\Models\Escrow\SettlementRecord;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Settlement and reconciliation. Settlement moves a recorded seller
 * payable to the provider payout stage; reconciliation compares
 * internal records with provider statements and records the outcome.
 */
class SettlementService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly AuditLogger $audit,
    ) {}

    public function settleRelease(EscrowRelease $release, User $actor, ?string $externalReference = null): SettlementRecord
    {
        if ($release->status !== \App\Enums\ReleaseStatus::COMPLETED) {
            throw new DomainException('Only completed releases can be settled.');
        }

        if (! $actor->hasEscrowAbility('escrow.settlements.view') && ! $actor->hasEscrowAbility('escrow.release.approve')) {
            throw new DomainException('Not authorized to settle releases.');
        }

        return DB::transaction(function () use ($release, $actor, $externalReference) {
            $settlement = SettlementRecord::query()->create([
                'escrow_release_id' => $release->id,
                'provider_code' => 'sandbox',
                'external_reference' => $externalReference,
                'amount' => bcsub((string) $release->amount, (string) $release->fee_amount, 2),
                'currency' => $release->currency,
                'status' => 'SETTLED',
                'settled_at' => now(),
            ]);

            $this->ledger->post(
                [
                    ['purpose' => 'SELLER_PAYABLE', 'direction' => 'DEBIT', 'amount' => $settlement->amount, 'memo' => 'Payout for release '.$release->id, 'party_type' => User::class, 'party_id' => $release->payee_user_id],
                    ['purpose' => 'PAYMENT_CLEARING', 'direction' => 'CREDIT', 'amount' => $settlement->amount, 'memo' => 'Provider payout '.($externalReference ?? '')],
                ],
                JournalEntryType::ADJUSTMENT,
                $release->transaction,
                'Settlement of release '.$release->id,
                'settlement-je-'.$release->id,
                $actor,
            );

            $this->audit->log('escrow.settlement.recorded', $settlement, null, ['release_id' => $release->id], null, $actor);

            return $settlement;
        });
    }

    /**
     * Compare one provider statement line against internal records.
     */
    public function reconcile(string $providerCode, string $externalReference, string $providerAmount, string $internalAmount, string $currency): ReconciliationRecord
    {
        $status = bccomp($providerAmount, $internalAmount, 2) === 0 ? 'MATCHED' : 'MISMATCH';

        $record = ReconciliationRecord::query()->create([
            'provider_code' => $providerCode,
            'external_reference' => $externalReference,
            'provider_amount' => $providerAmount,
            'internal_amount' => $internalAmount,
            'currency' => $currency,
            'status' => $status,
            'details' => ['difference' => bcsub($providerAmount, $internalAmount, 2)],
        ]);

        $this->audit->log('escrow.reconciliation.recorded', $record, null, ['status' => $status]);

        return $record;
    }
}
