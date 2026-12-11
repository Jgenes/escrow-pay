<?php

declare(strict_types=1);

use App\Enums\FundingStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\TransactionStatus;
use App\Models\Escrow\PaymentAttempt;
use App\Models\Escrow\TransactionFunding;
use App\Services\Escrow\FundingService;

it('initiates a payment and processes the provider confirmation webhook', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $buyer = $transaction->creator;

    $attempt = app(FundingService::class)->initiate($transaction, $buyer, 'sandbox');

    expect($attempt->status)->toBe(PaymentAttemptStatus::PENDING)
        ->and($attempt->provider_reference)->toStartWith('SBX-')
        ->and($transaction->fresh()->status)->toBe(TransactionStatus::PAYMENT_PROCESSING);

    $this->sendSandboxWebhook($attempt->provider_reference, (string) $attempt->amount, $attempt->currency)
        ->assertOk();

    $transaction = $transaction->fresh();
    expect($transaction->status)->toBe(TransactionStatus::IN_PROGRESS)
        ->and((string) $transaction->funded_amount)->toBe('100000.00')
        ->and($transaction->funded_at)->not->toBeNull();

    $funding = TransactionFunding::query()->firstOrFail();
    expect($funding->status)->toBe(FundingStatus::CONFIRMED);
});

it('never funds the same payment twice from duplicate callbacks', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $buyer = $transaction->creator;

    $attempt = app(FundingService::class)->initiate($transaction, $buyer, 'sandbox');

    $this->sendSandboxWebhook($attempt->provider_reference, (string) $attempt->amount, $attempt->currency, 'evt-fixed-1')->assertOk();

    // Exact same event id again -> duplicate, ignored.
    $duplicate = $this->sendSandboxWebhook($attempt->provider_reference, (string) $attempt->amount, $attempt->currency, 'evt-fixed-1');
    expect($duplicate->json('message'))->toContain('already processed');

    // Different event id, same payment -> attempt already confirmed.
    $second = $this->sendSandboxWebhook($attempt->provider_reference, (string) $attempt->amount, $attempt->currency, 'evt-fixed-2');
    expect($second->json('message'))->toContain('already confirmed');

    expect((string) $transaction->fresh()->funded_amount)->toBe('100000.00')
        ->and(TransactionFunding::query()->count())->toBe(1);
});

it('rejects webhooks whose amount does not match the payment attempt', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $buyer = $transaction->creator;

    $attempt = app(FundingService::class)->initiate($transaction, $buyer, 'sandbox');

    $this->sendSandboxWebhook($attempt->provider_reference, '1.00', 'TZS')->assertJson(['success' => false]);

    expect($transaction->fresh()->funded_amount)->toBe('0.00');
});

it('supports multiple partial funding contributions until the amount is complete', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction(['allow_partial_funding' => true]);
    $buyer = $transaction->creator;
    $funding = app(FundingService::class);

    $first = $funding->initiate($transaction, $buyer, 'sandbox', '40000.00');
    $this->sendSandboxWebhook($first->provider_reference, '40000.00');

    $transaction = $transaction->fresh();
    expect($transaction->status)->toBe(TransactionStatus::PAYMENT_PROCESSING)
        ->and((string) $transaction->funded_amount)->toBe('40000.00');

    $second = $funding->initiate($transaction, $buyer, 'sandbox', '60000.00');
    $this->sendSandboxWebhook($second->provider_reference, '60000.00');

    $transaction = $transaction->fresh();
    expect($transaction->isFullyFunded())->toBeTrue()
        ->and($transaction->status)->toBe(TransactionStatus::IN_PROGRESS);
});

it('refuses partial funding when the transaction requires full funding', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction(['allow_partial_funding' => false]);
    $buyer = $transaction->creator;

    expect(fn () => app(FundingService::class)->initiate($transaction, $buyer, 'sandbox', '5000.00'))
        ->toThrow(DomainException::class);
});

it('refuses funding that exceeds the outstanding balance', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction(['allow_partial_funding' => true]);
    $buyer = $transaction->creator;
    $funding = app(FundingService::class);

    $first = $funding->initiate($transaction, $buyer, 'sandbox', '90000.00');
    $this->sendSandboxWebhook($first->provider_reference, '90000.00');

    expect(fn () => $funding->initiate($transaction->fresh(), $buyer, 'sandbox', '20000.00'))
        ->toThrow(DomainException::class);
});

it('refuses payment initiation from a non-paying party', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $seller = $transaction->parties()->where('role', 'SELLER')->first()->user;

    $this->actingAs($seller)->post(route('escrow.fund', $transaction), [
        'provider_code' => 'sandbox',
    ])->assertSessionHasErrors('provider_code');
});

it('records an audit trail for funding confirmations', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $buyer = $transaction->creator;

    $attempt = app(FundingService::class)->initiate($transaction, $buyer, 'sandbox');
    $this->sendSandboxWebhook($attempt->provider_reference, (string) $attempt->amount);

    expect(\App\Models\Escrow\AuditLog::query()->where('action', 'escrow.funding.confirmed')->exists())->toBeTrue()
        ->and(\App\Models\Escrow\AuditLog::query()->where('action', 'escrow.funding.initiated')->exists())->toBeTrue();
});
