<?php

declare(strict_types=1);

namespace App\Services\Escrow;

use App\Enums\FundingStatus;
use App\Enums\JournalEntryType;
use App\Enums\PaymentAttemptStatus;
use App\Enums\TransactionStatus;
use App\Models\Escrow\EscrowTransaction;
use App\Models\Escrow\PaymentAttempt;
use App\Models\Escrow\TransactionFunding;
use App\Models\User;
use App\Services\Payments\ProviderManager;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Escrow funding. Funds are recorded only after trusted server-side
 * provider confirmation. The ledger distinguishes provider-confirmed
 * money (payment clearing) from internal escrow obligations.
 */
class FundingService
{
    public function __construct(
        private readonly ProviderManager $providers,
        private readonly LedgerService $ledger,
        private readonly TransactionLifecycle $lifecycle,
        private readonly AuditLogger $audit,
        private readonly StateMachine $stateMachine,
    ) {}

    /**
     * Start collecting funds for a transaction through a provider.
     */
    public function initiate(EscrowTransaction $transaction, User $payer, string $providerCode, ?string $amount = null, ?string $idempotencyKey = null): PaymentAttempt
    {
        if (! in_array($transaction->status, [TransactionStatus::AWAITING_FUNDING, TransactionStatus::PAYMENT_PROCESSING], true)) {
            throw new DomainException('This transaction is not open for funding.');
        }

        if ((int) $transaction->created_by !== (int) $payer->id && ! $payer->isStaff()) {
            $isPayerParty = $transaction->parties()
                ->where('user_id', $payer->id)
                ->whereIn('role', ['BUYER', 'CLIENT'])
                ->exists();
            if (! $isPayerParty) {
                throw new DomainException('Only the paying party may fund this transaction.');
            }
        }

        $amount = number_format((float) ($amount ?? bcsub((string) $transaction->amount, (string) $transaction->funded_amount, 2)), 2, '.', '');

        if (bccomp($amount, '0', 2) <= 0) {
            throw new DomainException('Funding amount must be greater than zero.');
        }

        $outstanding = bcsub((string) $transaction->amount, (string) $transaction->funded_amount, 2);
        if (bccomp($amount, $outstanding, 2) > 0) {
            throw new DomainException('Funding amount exceeds the outstanding balance of '.$outstanding.'.');
        }

        if ((int) $transaction->funded_amount === 0 && bccomp($amount, (string) $transaction->amount, 2) < 0 && ! $transaction->allow_partial_funding) {
            throw new DomainException('This transaction requires full funding. Partial payments are not permitted.');
        }

        $provider = $this->providers->driver($providerCode);

        $attempt = DB::transaction(function () use ($transaction, $payer, $providerCode, $amount, $idempotencyKey) {
            return PaymentAttempt::query()->create([
                'escrow_transaction_id' => $transaction->id,
                'user_id' => $payer->id,
                'provider_code' => $providerCode,
                'idempotency_key' => $idempotencyKey ?? 'fund-'.$transaction->reference.'-'.Str::uuid(),
                'amount' => $amount,
                'currency' => $transaction->currency,
                'status' => PaymentAttemptStatus::INITIATED,
            ]);
        });

        $initiation = $provider->initiate($attempt);

        $attempt->update([
            'provider_reference' => $initiation['provider_reference'] ?? null,
            'status' => PaymentAttemptStatus::PENDING,
            'initiation_payload' => $initiation,
        ]);

        if ($transaction->status === TransactionStatus::AWAITING_FUNDING) {
            $this->lifecycle->transition($transaction, TransactionStatus::PAYMENT_PROCESSING, $payer, 'Payment initiated via '.$providerCode.'.');
        } else {
            $this->lifecycle->recordEvent($transaction, 'PAYMENT_INITIATED', 'Additional payment initiated via '.$providerCode.'.', $payer, [
                'attempt_id' => $attempt->id,
                'amount' => $amount,
            ]);
        }

        $this->audit->log('escrow.funding.initiated', $attempt, null, ['amount' => $amount, 'provider' => $providerCode], null, $payer);

        return $attempt;
    }

    /**
     * Record provider-confirmed funds. Called from the verified webhook
     * path or by an authorized finance admin (manual bank confirmation).
     * Idempotent: one payment attempt funds at most once.
     */
    public function confirmAttempt(PaymentAttempt $attempt, FundingStatus $status = FundingStatus::CONFIRMED, ?User $actor = null): TransactionFunding
    {
        return DB::transaction(function () use ($attempt, $status, $actor) {
        $transaction = EscrowTransaction::query()->whereKey($attempt->escrow_transaction_id)->lockForUpdate()->firstOrFail();

        // Idempotency: never fund the same attempt twice.
        $existing = TransactionFunding::query()->where('payment_attempt_id', $attempt->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        if ($transaction->status === TransactionStatus::EXPIRED
            && bccomp((string) $transaction->funded_amount, '0', 2) === 0) {
            throw new DomainException('This transaction expired before funding and can no longer be funded.');
        }

        $outstanding = bcsub((string) $transaction->amount, (string) $transaction->funded_amount, 2);
        if (bccomp((string) $attempt->amount, $outstanding, 2) > 0) {
            throw new DomainException('Payment exceeds the outstanding transaction balance.');
        }

        $funding = TransactionFunding::query()->create([
            'escrow_transaction_id' => $transaction->id,
            'payment_attempt_id' => $attempt->id,
            'funded_by' => $attempt->user_id,
            'amount' => (string) $attempt->amount,
            'currency' => $attempt->currency,
            'source' => 'PROVIDER',
            'status' => $status,
            'idempotency_key' => 'funding-attempt-'.$attempt->id,
            'provider_reference' => $attempt->provider_reference,
            'confirmed_at' => $status === FundingStatus::CONFIRMED ? now() : null,
        ]);

        if ($status === FundingStatus::CONFIRMED) {
            // Double entry: provider-confirmed money in clearing, escrow
            // obligation to the parties.
            $this->ledger->post(
                [
                    ['purpose' => 'PAYMENT_CLEARING', 'direction' => 'DEBIT', 'amount' => (string) $attempt->amount, 'memo' => 'Provider confirmed payment '.($attempt->provider_reference ?? '')],
                    ['purpose' => 'ESCROW_LIABILITY', 'direction' => 'CREDIT', 'amount' => (string) $attempt->amount, 'memo' => 'Escrow held for '.$transaction->reference],
                ],
                JournalEntryType::FUNDING,
                $transaction,
                'Funding confirmed for '.$transaction->reference,
                $funding->idempotency_key,
                $actor,
            );

            $transaction->forceFill([
                'funded_amount' => bcadd((string) $transaction->funded_amount, (string) $attempt->amount, 2),
            ])->save();

            $this->lifecycle->recordEvent($transaction, 'FUNDING_CONFIRMED', sprintf('%s %s confirmed via %s.', $attempt->currency, $attempt->amount, $attempt->provider_code), $actor, [
                'funding_id' => $funding->id,
                'attempt_id' => $attempt->id,
            ]);

            $this->audit->log('escrow.funding.confirmed', $funding, null, ['amount' => (string) $attempt->amount], null, $actor);

            $this->applyFundedStatus($transaction, $actor);
        }

        return $funding;
        });
    }

    /**
     * Manual confirmation for provider flows where verification arrives
     * out-of-band (e.g. bank credit advice). Restricted to finance roles.
     */
    public function confirmManually(PaymentAttempt $attempt, User $actor, string $reason): TransactionFunding
    {
        if (! $actor->hasEscrowAbility('escrow.funding.confirm')) {
            throw new DomainException('You are not authorized to confirm payments manually.');
        }

        $attempt->update([
            'status' => PaymentAttemptStatus::SUCCESS,
            'confirmed_at' => now(),
            'verification_payload' => ['manual_confirmation' => true, 'reason' => $reason, 'by' => $actor->id],
        ]);

        return $this->confirmAttempt($attempt, FundingStatus::CONFIRMED, $actor);
    }

    private function applyFundedStatus(EscrowTransaction $transaction, ?User $actor): void
    {
        $transaction->refresh();

        if ($transaction->isFullyFunded()) {
            if ($transaction->status === TransactionStatus::PAYMENT_PROCESSING) {
                $transaction = $this->lifecycle->transition($transaction, TransactionStatus::FUNDED, $actor, 'Transaction fully funded. Funds are secured.');
                $this->lifecycle->transition($transaction, TransactionStatus::IN_PROGRESS, $actor, 'Work on the agreed service may begin.');
            }
        }
    }
}
