<?php

declare(strict_types=1);

use App\Enums\JournalEntryType;
use App\Models\Escrow\JournalEntry;
use App\Services\Escrow\FeeService;
use App\Services\Escrow\ReleaseService;

it('creates USD transactions without silent conversion', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction(['currency' => 'USD', 'amount' => '1000.00']);

    expect($transaction->currency)->toBe('USD')
        ->and((string) $transaction->amount)->toBe('1000.00');

    $this->fundTransaction($transaction);

    $entry = JournalEntry::query()->where('type', JournalEntryType::FUNDING)->firstOrFail();
    expect($entry->currency)->toBe('USD')
        ->and($entry->lines->pluck('currency')->unique()->all())->toBe(['USD']);
});

it('rejects currencies outside the supported list', function () {
    $this->seedEscrow();

    expect(fn () => $this->makeTransaction(['currency' => 'KES']))
        ->toThrow(DomainException::class);
});

it('computes platform fees from configuration with bcmath precision', function () {
    $fees = app(FeeService::class);

    // 250 basis points = 2.50%
    expect($fees->computePlatformFee('100000.00', 'TZS')['fee'])->toBe('2500.00')
        ->and($fees->computePlatformFee('100000.00', 'TZS')['net'])->toBe('97500.00')
        ->and($fees->computePlatformFee('33333.33', 'TZS')['fee'])->toBe('833.33')
        ->and($fees->computePlatformFee('100.00', 'TZS', 0)['fee'])->toBe('0.00');
});

it('honours the configured platform fee cap', function () {
    config(['escrow.fees.platform_fee_cap' => '500.00']);

    expect(app(FeeService::class)->computePlatformFee('100000.00', 'TZS')['fee'])->toBe('500.00');
});

it('never lets the fee exceed the released amount', function () {
    expect(app(FeeService::class)->computePlatformFee('10.00', 'TZS', 20000)['fee'])->toBe('10.00'); // 200% would exceed the amount
});

it('keeps multi-currency ledger entries strictly separated', function () {
    $this->seedEscrow();
    $tzs = $this->makeTransaction(['currency' => 'TZS']);
    $usd = $this->makeTransaction(['currency' => 'USD', 'amount' => '500.00']);

    $this->fundTransaction($tzs);
    $this->fundTransaction($usd);

    $usdEntry = JournalEntry::query()->where('type', JournalEntryType::FUNDING)->where('currency', 'USD')->firstOrFail();
    $usdBalance = app(\App\Services\Escrow\LedgerService::class)->balance('ESCROW_LIABILITY', 'USD', $usd->fresh());

    // Balance is debit-minus-credit: a funded escrow liability sits at -amount (credit-normal).
    expect($usdEntry->currency)->toBe('USD')
        ->and($usdBalance)->toBe('-500.00')
        ->and(app(\App\Services\Escrow\LedgerService::class)->balance('ESCROW_LIABILITY', 'TZS', $tzs->fresh()))->toBe('-100000.00');
});

it('charges fees on release in the transaction currency only', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction(['currency' => 'USD', 'amount' => '200.00']);
    $buyer = $transaction->creator;
    $this->fundTransaction($transaction);

    $sellerId = (int) $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user_id;
    $release = app(ReleaseService::class)->release($transaction->fresh(), '200.00', $sellerId, $buyer);

    expect($release->currency)->toBe('USD')
        ->and((string) $release->fee_amount)->toBe('5.00') // 2.5% of 200.00
        ->and(bcsub((string) $release->amount, (string) $release->fee_amount, 2))->toBe('195.00');
});
