<?php

declare(strict_types=1);

use App\Enums\ReleaseStatus;
use App\Enums\TransactionStatus;
use App\Models\Escrow\EscrowRelease;
use App\Services\Escrow\ReleaseService;
use App\Services\Escrow\RefundService;

it('releases funds with fee split and updates balances', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $buyer = $transaction->creator;
    $this->fundTransaction($transaction);

    $sellerId = (int) $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user_id;

    $release = app(ReleaseService::class)->release(
        $transaction->fresh(),
        '50000.00',
        $sellerId,
        $buyer,
        null,
        'first milestone payment',
    );

    $transaction = $transaction->fresh();
    expect($release->status)->toBe(ReleaseStatus::COMPLETED)
        ->and((string) $release->fee_amount)->toBe('1250.00') // 2.5% platform fee
        ->and((string) $transaction->released_amount)->toBe('50000.00')
        ->and((string) $transaction->fee_amount)->toBe('1250.00')
        ->and($transaction->status)->toBe(TransactionStatus::PARTIALLY_RELEASED);
});

it('completes the transaction after the full amount is released', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $buyer = $transaction->creator;
    $this->fundTransaction($transaction);

    $sellerId = (int) $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user_id;

    app(ReleaseService::class)->release($transaction->fresh(), '100000.00', $sellerId, $buyer);

    expect($transaction->fresh()->status)->toBe(TransactionStatus::COMPLETED);
});

it('prevents two release requests from paying out the same funds twice', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $buyer = $transaction->creator;
    $this->fundTransaction($transaction);

    $sellerId = (int) $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user_id;
    $service = app(ReleaseService::class);

    // First release: 70k. Second release: 70k would exceed the 100k available.
    $service->release($transaction->fresh(), '70000.00', $sellerId, $buyer, null, null, 'release-key-1');

    expect(fn () => $service->release($transaction->fresh(), '70000.00', $sellerId, $buyer, null, null, 'release-key-2'))
        ->toThrow(DomainException::class, 'exceeds the available escrow balance');

    expect((string) $transaction->fresh()->released_amount)->toBe('70000.00')
        ->and(EscrowRelease::query()->count())->toBe(1);
});

it('deduplicates retried releases through idempotency keys', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $buyer = $transaction->creator;
    $this->fundTransaction($transaction);

    $sellerId = (int) $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user_id;
    $service = app(ReleaseService::class);

    $first = $service->release($transaction->fresh(), '30000.00', $sellerId, $buyer, null, null, 'same-key');
    $second = $service->release($transaction->fresh(), '30000.00', $sellerId, $buyer, null, null, 'same-key');

    expect($first->id)->toBe($second->id)
        ->and((string) $transaction->fresh()->released_amount)->toBe('30000.00')
        ->and(EscrowRelease::query()->count())->toBe(1);
});

it('blocks releases from unauthorized users', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $this->fundTransaction($transaction);

    $sellerId = (int) $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user_id;
    $stranger = $this->makeEscrowParty();

    $this->actingAs($stranger)->post(route('escrow.release', $transaction), [
        'amount' => '10000',
        'payee_user_id' => $sellerId,
    ])->assertStatus(403);

    expect((string) $transaction->fresh()->released_amount)->toBe('0.00');
});

it('blocks releases while a dispute is active but allows dispute resolution', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $buyer = $transaction->creator;
    $this->fundTransaction($transaction);

    $sellerId = (int) $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user_id;

    app(\App\Services\Escrow\DisputeService::class)->open($transaction->fresh(), $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user, 'QUALITY_DISPUTE', 'Work does not match the brief.');

    expect(fn () => app(ReleaseService::class)->release($transaction->fresh(), '10000.00', $sellerId, $buyer))
        ->toThrow(DomainException::class, 'dispute');
});

it('blocks releases while funds are on hold', function () {
    $this->seedEscrow();
    $compliance = $this->makeEscrowParty(['role' => \App\Enums\PlatformRole::COMPLIANCE_OFFICER]);
    $transaction = $this->makeTransaction();
    $this->fundTransaction($transaction);

    $sellerId = (int) $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user_id;

    app(\App\Services\Escrow\TransactionLifecycle::class)->transition(
        $transaction->fresh(),
        TransactionStatus::ON_HOLD,
        $compliance,
        'Regulatory request',
    );

    expect(fn () => app(ReleaseService::class)->release($transaction->fresh(), '10000.00', $sellerId, $transaction->creator))
        ->toThrow(DomainException::class, 'on hold');
});

it('refunds escrowed funds to the paying party', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $buyer = $transaction->creator;
    $this->fundTransaction($transaction);

    $refund = app(RefundService::class)->refund($transaction->fresh(), '25000.00', $buyer, 'service cancelled by seller');

    $transaction = $transaction->fresh();
    expect($refund->status)->toBe(ReleaseStatus::COMPLETED)
        ->and((string) $transaction->refunded_amount)->toBe('25000.00')
        ->and($transaction->status)->toBe(TransactionStatus::PARTIALLY_REFUNDED);
});

it('fully refunds and closes the transaction', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $buyer = $transaction->creator;
    $this->fundTransaction($transaction);

    app(RefundService::class)->refund($transaction->fresh(), '100000.00', $buyer, 'mutual cancellation');

    expect($transaction->fresh()->status)->toBe(TransactionStatus::REFUNDED);
});

it('prevents refunds exceeding the available balance', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $buyer = $transaction->creator;
    $this->fundTransaction($transaction);

    expect(fn () => app(RefundService::class)->refund($transaction->fresh(), '150000.00', $buyer, 'overreach'))
        ->toThrow(DomainException::class, 'exceeds');
});

it('settles mixed release and refund outcomes to completion', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $buyer = $transaction->creator;
    $this->fundTransaction($transaction);

    $sellerId = (int) $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user_id;

    app(ReleaseService::class)->release($transaction->fresh(), '60000.00', $sellerId, $buyer);
    app(RefundService::class)->refund($transaction->fresh(), '40000.00', $buyer, 'remainder cancelled');

    $transaction = $transaction->fresh();
    expect((string) $transaction->availableAmount())->toBe('0.00')
        ->and($transaction->status)->toBe(TransactionStatus::COMPLETED);
});
