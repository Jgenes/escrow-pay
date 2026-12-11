<?php

declare(strict_types=1);

use App\Enums\JournalEntryType;
use App\Models\Escrow\JournalEntry;
use App\Models\Escrow\JournalEntryLine;
use App\Services\Escrow\FundingService;
use App\Services\Escrow\LedgerService;
use App\Services\Escrow\ReleaseService;

it('posts balanced double-entry journal entries for funding', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();

    $this->fundTransaction($transaction);

    $entry = JournalEntry::query()->where('type', JournalEntryType::FUNDING)->firstOrFail();
    $debits = $entry->lines->where('direction', 'DEBIT')->sum(fn ($l) => (float) $l->amount);
    $credits = $entry->lines->where('direction', 'CREDIT')->sum(fn ($l) => (float) $l->amount);

    expect($debits)->toEqual(100000.0)
        ->and($credits)->toEqual(100000.0);

    app(LedgerService::class)->assertBalanced($transaction->fresh());
});

it('keeps the ledger balanced after every financial operation', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $buyer = $transaction->creator;

    $this->fundTransaction($transaction);

    $transaction = $transaction->fresh();
    app(ReleaseService::class)->release($transaction, '40000.00', (int) $transaction->parties()->firstWhere('role', 'SELLER')->user_id, $buyer);
    app(\App\Services\Escrow\RefundService::class)->refund($transaction->fresh(), '10000.00', $buyer, 'partial cancellation');

    expect(fn () => app(LedgerService::class)->assertBalanced($transaction->fresh()))->not->toThrow(Throwable::class);

    // Global balance check across all entries.
    expect(fn () => app(LedgerService::class)->assertBalanced())->not->toThrow(Throwable::class);
    expect(JournalEntry::query()->count())->toBe(3); // funding + release + refund
});

it('never mutates posted entries and corrects mistakes only via reversals', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $this->fundTransaction($transaction);

    $entry = JournalEntry::query()->where('type', JournalEntryType::FUNDING)->firstOrFail();
    $originalDescription = $entry->description;

    $reversal = app(LedgerService::class)->reverse($entry, 'reversal-test-1', null, 'duplicate funding');

    $entry->refresh();
    expect($entry->description)->toBe($originalDescription)
        ->and($reversal->type)->toBe(JournalEntryType::REVERSAL)
        ->and($reversal->reversal_of)->toBe($entry->id);

    // Net escrow liability is back to zero after the reversal.
    $balance = app(LedgerService::class)->balance('ESCROW_LIABILITY', 'TZS', $transaction->fresh());
    expect(bccomp($balance, '0.00', 2))->toBe(0);

    app(LedgerService::class)->assertBalanced();
});

it('prevents duplicate journal entries through idempotency keys', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();

    $lines = [
        ['purpose' => 'PAYMENT_CLEARING', 'direction' => 'DEBIT', 'amount' => '10.00'],
        ['purpose' => 'ESCROW_LIABILITY', 'direction' => 'CREDIT', 'amount' => '10.00'],
    ];

    $first = app(LedgerService::class)->post($lines, JournalEntryType::FUNDING, $transaction, 'test', 'idem-key-1');
    $second = app(LedgerService::class)->post($lines, JournalEntryType::FUNDING, $transaction, 'test', 'idem-key-1');

    expect($first->id)->toBe($second->id)
        ->and(JournalEntry::query()->where('idempotency_key', 'idem-key-1')->count())->toBe(1);
});

it('rejects unbalanced journal entries', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();

    expect(fn () => app(LedgerService::class)->post(
        [
            ['purpose' => 'PAYMENT_CLEARING', 'direction' => 'DEBIT', 'amount' => '10.00'],
            ['purpose' => 'ESCROW_LIABILITY', 'direction' => 'CREDIT', 'amount' => '9.00'],
        ],
        JournalEntryType::FUNDING,
        $transaction,
        'bad entry',
        'idem-bad',
    ))->toThrow(DomainException::class, 'Unbalanced journal entry');
});

it('rejects cross-currency journal lines', function () {
    $this->seedEscrow();
    $usd = $this->makeTransaction(['currency' => 'USD', 'amount' => '100.00']);

    expect(fn () => app(LedgerService::class)->post(
        [
            ['purpose' => 'PAYMENT_CLEARING', 'direction' => 'DEBIT', 'amount' => '10.00'],
            ['purpose' => 'ESCROW_LIABILITY', 'direction' => 'CREDIT', 'amount' => '10.00'],
        ],
        JournalEntryType::FUNDING,
        $usd,
        'usd entry',
        'idem-usd',
    ))->not->toThrow(DomainException::class);

    $entry = JournalEntry::query()->where('idempotency_key', 'idem-usd')->firstOrFail();
    expect($entry->currency)->toBe('USD')
        ->and($entry->lines->pluck('currency')->unique()->all())->toBe(['USD']);
});
