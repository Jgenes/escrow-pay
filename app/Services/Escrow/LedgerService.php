<?php

declare(strict_types=1);

namespace App\Services\Escrow;

use App\Enums\JournalEntryType;
use App\Enums\LedgerAccountType;
use App\Models\Escrow\EscrowTransaction;
use App\Models\Escrow\JournalEntry;
use App\Models\Escrow\JournalEntryLine;
use App\Models\Escrow\LedgerAccount;
use App\Models\User;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Double-entry ledger. Every financial operation posts a balanced
 * journal entry. Posted entries are immutable: corrections only via
 * reversal entries. Amounts are decimal-safe (bcmath, scale 2) and a
 * single entry never mixes currencies.
 */
class LedgerService
{
    /**
     * Platform chart of accounts, one account per currency.
     * code pattern: {PURPOSE}-{CURRENCY}
     */
    public const PURPOSES = [
        'PAYMENT_CLEARING' => ['type' => LedgerAccountType::ASSET, 'name' => 'Payment Provider Clearing'],
        'ESCROW_LIABILITY' => ['type' => LedgerAccountType::LIABILITY, 'name' => 'Escrow Liability'],
        'SELLER_PAYABLE' => ['type' => LedgerAccountType::LIABILITY, 'name' => 'Seller Payable'],
        'REFUND_PAYABLE' => ['type' => LedgerAccountType::LIABILITY, 'name' => 'Customer Refund Payable'],
        'PLATFORM_REVENUE' => ['type' => LedgerAccountType::REVENUE, 'name' => 'Platform Fee Revenue'],
        'GATEWAY_EXPENSE' => ['type' => LedgerAccountType::EXPENSE, 'name' => 'Payment Gateway Charges'],
        'WALLET_LIABILITY' => ['type' => LedgerAccountType::LIABILITY, 'name' => 'Airlipa Wallet Liability'],
    ];

    public function accountFor(string $purpose, string $currency): LedgerAccount
    {
        if (! isset(self::PURPOSES[$purpose])) {
            throw new DomainException('Unknown ledger account purpose: '.$purpose);
        }

        $currency = strtoupper($currency);
        $code = $purpose.'-'.$currency;

        $account = LedgerAccount::query()->where('code', $code)->first();

        if ($account === null) {
            $meta = self::PURPOSES[$purpose];
            $account = LedgerAccount::query()->create([
                'code' => $code,
                'name' => $meta['name'].' ('.$currency.')',
                'type' => $meta['type'],
                'currency' => $currency,
                'purpose' => $purpose,
            ]);
        }

        return $account;
    }

    /**
     * Post a balanced journal entry.
     *
     * @param list<array{purpose: string, direction: 'DEBIT'|'CREDIT', amount: string|float|int, memo?: ?string, party_type?: ?string, party_id?: ?int}> $lines
     */
    public function post(
        array $lines,
        JournalEntryType $type,
        ?EscrowTransaction $transaction,
        string $description,
        string $idempotencyKey,
        ?User $actor = null,
        ?JournalEntry $reversalOf = null,
    ): JournalEntry {
        $existing = JournalEntry::query()->where('idempotency_key', $idempotencyKey)->first();
        if ($existing !== null) {
            return $existing;
        }

        if ($lines === []) {
            throw new DomainException('A journal entry requires at least one line.');
        }

        $currency = strtoupper((string) ($transaction?->currency ?? config('escrow.default_currency')));
        $debits = '0.00';
        $credits = '0.00';

        $normalized = [];
        foreach ($lines as $line) {
            $amount = number_format((float) $line['amount'], 2, '.', '');
            if (bccomp($amount, '0', 2) <= 0) {
                throw new DomainException('Journal line amounts must be greater than zero.');
            }
            if (! in_array($line['direction'], ['DEBIT', 'CREDIT'], true)) {
                throw new DomainException('Journal line direction must be DEBIT or CREDIT.');
            }

            $normalized[] = [
                'purpose' => $line['purpose'],
                'direction' => $line['direction'],
                'amount' => $amount,
                'memo' => $line['memo'] ?? null,
                'party_type' => $line['party_type'] ?? null,
                'party_id' => $line['party_id'] ?? null,
            ];

            if ($line['direction'] === 'DEBIT') {
                $debits = bcadd($debits, $amount, 2);
            } else {
                $credits = bcadd($credits, $amount, 2);
            }
        }

        if (bccomp($debits, $credits, 2) !== 0) {
            throw new DomainException(sprintf(
                'Unbalanced journal entry: debits %s != credits %s.',
                $debits,
                $credits,
            ));
        }

        return DB::transaction(function () use ($normalized, $type, $transaction, $description, $idempotencyKey, $actor, $reversalOf, $currency, $debits) {
            try {
                $entry = JournalEntry::query()->create([
                    'entry_no' => $this->nextEntryNo(),
                    'type' => $type,
                    'escrow_transaction_id' => $transaction?->id,
                    'description' => $description,
                    'currency' => $currency,
                    'total_amount' => $debits,
                    'idempotency_key' => $idempotencyKey,
                    'reversal_of' => $reversalOf?->id,
                    'posted_by' => $actor?->id,
                    'posted_at' => now(),
                    'created_at' => now(),
                ]);
            } catch (QueryException $e) {
                // Idempotent replay: another worker posted the same key first.
                $existing = JournalEntry::query()->where('idempotency_key', $idempotencyKey)->first();
                if ($existing !== null) {
                    return $existing;
                }
                throw $e;
            }

            foreach ($normalized as $line) {
                JournalEntryLine::query()->create([
                    'journal_entry_id' => $entry->id,
                    'ledger_account_id' => $this->accountFor($line['purpose'], $currency)->id,
                    'direction' => $line['direction'],
                    'amount' => $line['amount'],
                    'currency' => $currency,
                    'memo' => $line['memo'],
                    'party_type' => $line['party_type'],
                    'party_id' => $line['party_id'],
                ]);
            }

            return $entry->load('lines');
        });
    }

    /**
     * Corrections never mutate history: post a mirrored REVERSAL entry.
     */
    public function reverse(JournalEntry $entry, string $idempotencyKey, ?User $actor = null, string $reason = 'Correction'): JournalEntry
    {
        $lines = $entry->lines->map(fn (JournalEntryLine $line) => [
            'purpose' => $line->account->purpose,
            'direction' => $line->direction === 'DEBIT' ? 'CREDIT' : 'DEBIT',
            'amount' => (string) $line->amount,
            'memo' => 'Reversal of JE-'.$entry->id.': '.$reason,
            'party_type' => $line->party_type,
            'party_id' => $line->party_id,
        ])->all();

        return $this->post(
            $lines,
            JournalEntryType::REVERSAL,
            $entry->transaction,
            'Reversal of '.$entry->entry_no.' - '.$reason,
            $idempotencyKey,
            $actor,
            $entry,
        );
    }

    /**
     * Signed net movement on a purpose account (debits positive for
     * asset/expense purposes, credits positive for liability/revenue).
     */
    public function balance(string $purpose, string $currency, ?EscrowTransaction $transaction = null): string
    {
        $account = $this->accountFor($purpose, $currency);

        $query = JournalEntryLine::query()
            ->where('ledger_account_id', $account->id);

        if ($transaction !== null) {
            $query->whereHas('entry', fn ($q) => $q->where('escrow_transaction_id', $transaction->id));
        }

        $lines = $query->get(['direction', 'amount']);

        $net = '0.00';
        foreach ($lines as $line) {
            $net = $line->direction === 'DEBIT'
                ? bcadd($net, (string) $line->amount, 2)
                : bcsub($net, (string) $line->amount, 2);
        }

        return $net;
    }

    /**
     * Assert the whole ledger (optionally per transaction) is balanced.
     */
    public function assertBalanced(?EscrowTransaction $transaction = null): void
    {
        $query = JournalEntry::query()->with('lines');
        if ($transaction !== null) {
            $query->where('escrow_transaction_id', $transaction->id);
        }

        foreach ($query->cursor() as $entry) {
            $debits = '0.00';
            $credits = '0.00';
            foreach ($entry->lines as $line) {
                if ($line->direction === 'DEBIT') {
                    $debits = bcadd($debits, (string) $line->amount, 2);
                } else {
                    $credits = bcadd($credits, (string) $line->amount, 2);
                }
            }
            if (bccomp($debits, $credits, 2) !== 0) {
                throw new DomainException('Ledger imbalance detected on '.$entry->entry_no.'.');
            }
        }
    }

    private function nextEntryNo(): string
    {
        $sequence = (JournalEntry::query()->max('id') ?? 0) + 1;

        return sprintf('JE-%s-%06d', now()->format('Ymd'), $sequence);
    }
}
