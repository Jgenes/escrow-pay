<?php

declare(strict_types=1);

use App\Enums\PartyRole;
use App\Enums\TransactionStatus;
use App\Models\Escrow\EscrowRelease;
use App\Models\Escrow\PaymentAttempt;
use App\Services\Escrow\FundingService;
use App\Services\Escrow\ReleaseService;
use App\Services\Escrow\TransactionService;

it('distributes released funds across multiple parties proportionally', function () {
    $this->seedEscrow();

    $buyer = $this->makeEscrowParty();
    $sellerA = $this->makeEscrowParty();
    $sellerB = $this->makeEscrowParty();

    $transaction = $this->makeTransaction([
        'buyer' => $buyer,
        'seller' => $sellerA,
        'payees' => [
            ['user_id' => (int) $sellerA->id, 'distribution_share' => '70.00'],
            ['user_id' => (int) $sellerB->id, 'distribution_share' => '30.00'],
        ],
    ]);

    // Every invited party must accept before funding opens.
    app(TransactionService::class)->accept($transaction->fresh(), $sellerB);

    // Both receiving parties carry validated distribution shares.
    expect((float) $transaction->parties()->firstWhere('user_id', $sellerA->id)->distribution_share)->toBe(70.0)
        ->and((float) $transaction->parties()->firstWhere('user_id', $sellerB->id)->distribution_share)->toBe(30.0);

    $this->fundTransaction($transaction);

    app(ReleaseService::class)->release($transaction->fresh(), '70000.00', (int) $sellerA->id, $buyer, null, 'share of seller A');
    app(ReleaseService::class)->release($transaction->fresh(), '30000.00', (int) $sellerB->id, $buyer, null, 'share of seller B');

    $releases = EscrowRelease::query()->get();
    expect($releases->count())->toBe(2)
        ->and((string) $releases->firstWhere('payee_user_id', $sellerA->id)->amount)->toBe('70000.00')
        ->and((string) $releases->firstWhere('payee_user_id', $sellerB->id)->amount)->toBe('30000.00')
        ->and($transaction->fresh()->status)->toBe(TransactionStatus::COMPLETED);
});

it('rejects distribution shares that do not add up to 100 percent', function () {
    $this->seedEscrow();

    $buyer = $this->makeEscrowParty();
    $sellerA = $this->makeEscrowParty();
    $sellerB = $this->makeEscrowParty();

    expect(fn () => $this->makeTransaction([
        'buyer' => $buyer,
        'seller' => $sellerA,
        'payees' => [
            ['user_id' => (int) $sellerA->id, 'distribution_share' => '70.00'],
            ['user_id' => (int) $sellerB->id, 'distribution_share' => '20.00'],
        ],
    ]))->toThrow(DomainException::class, '100%');
});

it('amends transaction terms with opposing-party approval', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $buyer = $transaction->creator;
    $seller = $transaction->fresh()->parties()->firstWhere('role', PartyRole::SELLER)->user;

    $amendment = app(TransactionService::class)->requestAmendment(
        $transaction->fresh(),
        $buyer,
        ['amount' => '150000.00'],
        'Increase budget for extra scope',
    );

    expect($amendment->status)->toBe('PENDING')
        ->and($transaction->fresh()->status)->toBe(TransactionStatus::AWAITING_FUNDING);

    app(TransactionService::class)->approveAmendment($amendment, $seller);

    $transaction = $transaction->fresh();
    expect((string) $transaction->amount)->toBe('150000.00')
        ->and($amendment->fresh()->status)->toBe('APPROVED')
        ->and($transaction->agreements()->count())->toBe(2); // versioned agreement, not overwritten
});

it('prevents the requester from approving their own amendment', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $buyer = $transaction->creator;

    $amendment = app(TransactionService::class)->requestAmendment($transaction->fresh(), $buyer, ['description' => 'New scope'], 'self approval attempt');

    expect(fn () => app(TransactionService::class)->approveAmendment($amendment, $buyer))
        ->toThrow(DomainException::class, 'opposing party');
});

it('rejects amendments without applying the changes', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $buyer = $transaction->creator;
    $seller = $transaction->fresh()->parties()->firstWhere('role', PartyRole::SELLER)->user;

    $amendment = app(TransactionService::class)->requestAmendment($transaction->fresh(), $buyer, ['amount' => '50000.00'], 'Lower the amount');

    app(TransactionService::class)->rejectAmendment($amendment, $seller, 'Scope is unchanged.');

    expect($amendment->fresh()->status)->toBe('REJECTED')
        ->and((string) $transaction->fresh()->amount)->toBe('100000.00');
});

it('does not allow amount changes once funds are held in escrow', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $this->fundTransaction($transaction);

    $seller = $transaction->fresh()->parties()->firstWhere('role', PartyRole::SELLER)->user;
    $amendment = app(TransactionService::class)->requestAmendment($transaction->fresh(), $transaction->creator, ['amount' => '90000.00'], 'Too late');

    expect(fn () => app(TransactionService::class)->approveAmendment($amendment, $seller))
        ->toThrow(DomainException::class, 'cannot change after funding');
});

it('records partial payments without double-counting confirmations', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction(['allow_partial_funding' => true]);
    $buyer = $transaction->creator;

    $attemptOne = app(FundingService::class)->initiate($transaction->fresh(), $buyer, 'sandbox', '40000.00');
    $this->sendSandboxWebhook($attemptOne->provider_reference, '40000.00', 'TZS', 'evt-part-1');

    expect((string) $transaction->fresh()->funded_amount)->toBe('40000.00')
        ->and($transaction->fresh()->status)->toBe(TransactionStatus::PAYMENT_PROCESSING);

    // Replay of the same provider event must not double-count.
    $this->sendSandboxWebhook($attemptOne->provider_reference, '40000.00', 'TZS', 'evt-part-1');
    expect((string) $transaction->fresh()->funded_amount)->toBe('40000.00');

    $attemptTwo = app(FundingService::class)->initiate($transaction->fresh(), $buyer, 'sandbox', '60000.00');
    $this->sendSandboxWebhook($attemptTwo->provider_reference, '60000.00', 'TZS', 'evt-part-2');

    $transaction = $transaction->fresh();
    expect((string) $transaction->funded_amount)->toBe('100000.00')
        ->and($transaction->status)->toBe(TransactionStatus::IN_PROGRESS)
        ->and(PaymentAttempt::query()->where('status', \App\Enums\PaymentAttemptStatus::SUCCESS)->count())->toBe(2);
});

it('keeps every fund movement traceable through the timeline and audit log', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $buyer = $transaction->creator;

    $this->fundTransaction($transaction);
    $sellerId = (int) $transaction->fresh()->parties()->firstWhere('role', PartyRole::SELLER)->user_id;
    app(ReleaseService::class)->release($transaction->fresh(), '100000.00', $sellerId, $buyer);

    $timeline = $transaction->fresh()->events()->pluck('type')->all();

    expect($timeline)->toContain('TRANSACTION_CREATED')
        ->and($timeline)->toContain('PARTY_ACCEPTED')
        ->and($timeline)->toContain('STATUS_PAYMENT_PROCESSING')
        ->and($timeline)->toContain('FUNDING_CONFIRMED')
        ->and($timeline)->toContain('FUNDS_RELEASED')
        ->and($timeline)->toContain('STATUS_COMPLETED');

    expect(\App\Models\Escrow\AuditLog::query()->count())->toBeGreaterThan(6);
});
