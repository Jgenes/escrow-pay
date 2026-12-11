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
use App\Services\DemoTransferService;
use App\Services\Payments\ProviderManager;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Escrow funding. Funds are recorded only after trusted server-side
 * confirmation. The ledger distinguishes provider-confirmed money
 * (payment clearing), Airlipa Wallet transfers (wallet liability) and
 * internal escrow obligations.
 */
class FundingService
{
    public function __construct(
        private readonly ProviderManager $providers,
        private readonly LedgerService $ledger,
        private readonly TransactionLifecycle $lifecycle,
        private readonly AuditLogger $audit,
        private readonly StateMachine $stateMachine,
        private readonly DemoTransferService $wallet,
    ) {}

    /**
     * Start collecting funds for a transaction through a payment provider
     * (sandbox gateways, mobile money, bank gateways).
     *
     * @param array{phone?: ?string} $context payer contact details for
     *                                         mobile-money initiations
     */
    public function initiate(EscrowTransaction $transaction, User $payer, string $providerCode, ?string $amount = null, ?string $idempotencyKey = null, array $context = []): PaymentAttempt
    {
        $amount = $this->validateFundingRequest($transaction, $payer, $amount);

        $provider = $this->providers->driver($providerCode);

        $requestedPhone = isset($context['phone']) && $context['phone'] !== '' && $context['phone'] !== null
            ? (string) $context['phone']
            : null;

        $attempt = DB::transaction(function () use ($transaction, $payer, $providerCode, $amount, $idempotencyKey, $requestedPhone) {
            return PaymentAttempt::query()->create([
                'escrow_transaction_id' => $transaction->id,
                'user_id' => $payer->id,
                'provider_code' => $providerCode,
                'idempotency_key' => $idempotencyKey ?? 'fund-'.$transaction->reference.'-'.Str::uuid(),
                'amount' => $amount,
                'currency' => $transaction->currency,
                'status' => PaymentAttemptStatus::INITIATED,
                'initiation_payload' => $requestedPhone !== null ? ['requested_phone' => $requestedPhone] : null,
            ]);
        });

        try {
            $initiation = $provider->initiate($attempt);
        } catch (Throwable $e) {
            // Never leave a dangling initiated attempt: a failed initiation
            // is recorded as failed and the error surfaces to the payer.
            $attempt->update([
                'status' => PaymentAttemptStatus::FAILED,
                'verification_payload' => ['error' => $e->getMessage()],
            ]);

            throw $e;
        }

        $attempt->update([
            'provider_reference' => $initiation['provider_reference'] ?? null,
            'status' => PaymentAttemptStatus::PENDING,
            'initiation_payload' => array_merge(
                $initiation,
                $requestedPhone !== null ? ['requested_phone' => $requestedPhone] : [],
            ),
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
     * Fund escrow instantly from the payer's Airlipa Wallet. The wallet is
     * debited (money already held by the platform) and the escrow ledger
     * shifts the obligation from wallet liability to escrow liability.
     */
    public function fundFromWallet(EscrowTransaction $transaction, User $payer, ?string $amount = null): TransactionFunding
    {
        $amount = $this->validateFundingRequest($transaction, $payer, $amount);

        if (strtoupper((string) $transaction->currency) !== 'TZS') {
            throw new DomainException('Airlipa Wallet balances are held in TZS. Fund '.$transaction->currency.' escrow with mobile money or a bank transfer.');
        }

        if (bccomp($amount, number_format((float) $amount, 0, '.', ''), 2) !== 0) {
            throw new DomainException('Airlipa Wallet transfers use whole TZS amounts.');
        }

        return DB::transaction(function () use ($transaction, $payer, $amount): TransactionFunding {
            if ($transaction->status === TransactionStatus::AWAITING_FUNDING) {
                $this->lifecycle->transition($transaction, TransactionStatus::PAYMENT_PROCESSING, $payer, 'Wallet transfer initiated.');
            }

            $transfer = $this->wallet->fundEscrow($payer, (int) $amount, (string) $transaction->reference);

            $attempt = PaymentAttempt::query()->create([
                'escrow_transaction_id' => $transaction->id,
                'user_id' => $payer->id,
                'provider_code' => 'wallet',
                'idempotency_key' => 'wallet-fund-'.$transaction->reference.'-'.Str::uuid(),
                'amount' => $amount,
                'currency' => $transaction->currency,
                'status' => PaymentAttemptStatus::SUCCESS,
                'provider_reference' => $transfer->reference,
                'initiation_payload' => ['source' => 'airlipa_wallet', 'transfer_reference' => $transfer->reference],
                'confirmed_at' => now(),
            ]);

            return $this->confirmAttempt($attempt, FundingStatus::CONFIRMED, $payer);
        });
    }

    /**
     * Start a direct bank transfer to the escrow collection account. The
     * payer receives a reference; the escrow is funded only after finance
     * confirms the bank credit against that reference — never before.
     */
    public function initiateBankTransfer(EscrowTransaction $transaction, User $payer, ?string $amount = null): PaymentAttempt
    {
        $amount = $this->validateFundingRequest($transaction, $payer, $amount);

        $reference = 'BNK-'.(string) random_int(100_000_000_000, 999_999_999_999);
        $bank = (array) config('escrow.bank_transfer');

        $instructions = sprintf(
            'Transfer %s %s to %s (account %s%s) using reference %s. The escrow is funded once finance confirms the bank credit.',
            $transaction->currency,
            $amount,
            (string) ($bank['account_name'] ?? 'the Airlipa escrow collection account'),
            (string) ($bank['account_number'] ?? '') !== '' ? (string) $bank['account_number'] : 'not yet configured',
            ! empty($bank['bank_name']) ? ' at '.$bank['bank_name'] : '',
            $reference,
        );

        $attempt = PaymentAttempt::query()->create([
            'escrow_transaction_id' => $transaction->id,
            'user_id' => $payer->id,
            'provider_code' => 'bank_transfer',
            'idempotency_key' => 'bank-fund-'.$transaction->reference.'-'.Str::uuid(),
            'amount' => $amount,
            'currency' => $transaction->currency,
            'status' => PaymentAttemptStatus::PENDING,
            'provider_reference' => $reference,
            'initiation_payload' => ['instructions' => $instructions, 'bank' => $bank, 'control_number' => $reference],
        ]);

        if ($transaction->status === TransactionStatus::AWAITING_FUNDING) {
            $this->lifecycle->transition($transaction, TransactionStatus::PAYMENT_PROCESSING, $payer, 'Bank transfer initiated with reference '.$reference.'.');
        } else {
            $this->lifecycle->recordEvent($transaction, 'PAYMENT_INITIATED', 'Additional bank transfer initiated with reference '.$reference.'.', $payer, [
                'attempt_id' => $attempt->id,
                'amount' => $amount,
            ]);
        }

        $this->audit->log('escrow.funding.initiated', $attempt, null, ['amount' => $amount, 'provider' => 'bank_transfer'], null, $payer);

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

        // The rail the money actually arrived on decides the ledger pair
        // and how refunds return it later.
        $source = match ($attempt->provider_code) {
            'wallet' => 'WALLET',
            'bank_transfer' => 'BANK',
            default => 'PROVIDER',
        };

        $funding = TransactionFunding::query()->create([
            'escrow_transaction_id' => $transaction->id,
            'payment_attempt_id' => $attempt->id,
            'funded_by' => $attempt->user_id,
            'amount' => (string) $attempt->amount,
            'currency' => $attempt->currency,
            'source' => $source,
            'status' => $status,
            'idempotency_key' => 'funding-attempt-'.$attempt->id,
            'provider_reference' => $attempt->provider_reference,
            'confirmed_at' => $status === FundingStatus::CONFIRMED ? now() : null,
        ]);

        if ($status === FundingStatus::CONFIRMED) {
            $debitPurpose = $source === 'WALLET' ? 'WALLET_LIABILITY' : 'PAYMENT_CLEARING';
            $debitMemo = match ($source) {
                'WALLET' => 'Airlipa Wallet transfer for '.$transaction->reference,
                'BANK' => 'Bank transfer confirmed '.($attempt->provider_reference ?? ''),
                default => 'Provider confirmed payment '.($attempt->provider_reference ?? ''),
            };

            // Double entry: money in on the funding rail (provider clearing,
            // bank clearing or the payer's wallet liability), escrow
            // obligation to the parties.
            $this->ledger->post(
                [
                    ['purpose' => $debitPurpose, 'direction' => 'DEBIT', 'amount' => (string) $attempt->amount, 'memo' => $debitMemo],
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

    /**
     * Shared business rules for any funding initiation: open status, only
     * the paying party (or staff), amount bounds and the partial-funding
     * policy. Returns the normalized amount.
     */
    private function validateFundingRequest(EscrowTransaction $transaction, User $payer, ?string $amount): string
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

        return $amount;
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
