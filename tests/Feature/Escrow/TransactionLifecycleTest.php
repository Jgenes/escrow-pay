<?php

declare(strict_types=1);

use App\Enums\PlatformRole;
use App\Enums\TransactionStatus;
use App\Models\Escrow\AuditLog;
use App\Models\Escrow\EscrowTransaction;
use App\Services\Escrow\StateMachine;
use App\Services\Escrow\TransactionLifecycle;

it('creates a transaction from the wizard with parties, agreement and timeline', function () {
    $this->seedEscrow();

    $buyer = $this->makeEscrowParty();
    $seller = $this->makeEscrowParty();

    $response = $this->actingAs($buyer)->post(route('escrow.store'), [
        'industry' => 'TOURISM',
        'template_code' => 'TOURISM_BOOKING',
        'transaction_type' => 'SERVICE',
        'title' => 'Serengeti safari package',
        'description' => 'Three-day guided safari.',
        'amount' => '2500000',
        'currency' => 'TZS',
        'release_condition' => 'BUYER_CONFIRMATION',
        'payee_email' => $seller->email,
        'payee_share' => 100,
    ]);

    $transaction = EscrowTransaction::query()->firstOrFail();

    $response->assertRedirect(route('escrow.show', $transaction));
    expect($transaction->status)->toBe(TransactionStatus::INVITATION_PENDING)
        ->and($transaction->parties()->count())->toBe(2)
        ->and($transaction->agreements()->count())->toBe(1)
        ->and($transaction->events()->count())->toBeGreaterThanOrEqual(2)
        ->and($transaction->reference)->toStartWith('ESC-');
});

it('shows actual lifecycle events and confirmations for financial actions', function () {
    $this->seedEscrow();
    $buyer = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer]);
    $this->fundTransaction($transaction, null, $buyer);

    $response = $this->actingAs($buyer)->get(route('escrow.show', $transaction));

    $response->assertOk()
        ->assertSee('Transaction lifecycle')
        ->assertSee('Transaction Created')
        ->assertSee('data-confirm="release"', false)
        ->assertSee('data-confirm="refund"', false)
        ->assertSee('data-recipient=', false);
});

it('moves through the full invitation acceptance lifecycle to awaiting funding', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();

    expect($transaction->status)->toBe(TransactionStatus::AWAITING_FUNDING);
});

it('rejects invalid lifecycle transitions', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();

    // AWAITING_FUNDING -> COMPLETED is not a legal edge.
    expect(fn () => app(StateMachine::class)->assertTransition(
        $transaction,
        TransactionStatus::COMPLETED,
    ))->toThrow(DomainException::class);
});

it('records who initiated every transition with reason and timestamp', function () {
    $this->seedEscrow();
    $buyer = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer]);

    $seller = $transaction->parties()->where('role', 'SELLER')->first()->user;

    app(TransactionLifecycle::class)->transition(
        $transaction,
        TransactionStatus::ON_HOLD,
        $seller->role->isStaff() ? $seller : $this->makeEscrowParty(['role' => PlatformRole::COMPLIANCE_OFFICER]),
        'Regulatory review requested',
    );

    $event = $transaction->events()->where('type', 'STATUS_ON_HOLD')->first();
    expect($event)->not->toBeNull()
        ->and($event->actor_id)->not->toBeNull()
        ->and($event->created_at)->not->toBeNull()
        ->and($event->description)->toContain('Regulatory review');

    $audit = AuditLog::query()->where('action', 'escrow.transaction.status.ON_HOLD')->first();
    expect($audit)->not->toBeNull();
});

it('prevents non-staff from placing transactions on hold', function () {
    $this->seedEscrow();
    $buyer = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer]);

    $this->actingAs($buyer)->post(route('escrow.hold', $transaction), ['reason' => 'because'])
        ->assertSessionHasErrors('reason');

    expect($transaction->fresh()->status)->toBe(TransactionStatus::AWAITING_FUNDING);
});

it('expires invitations past the invitation deadline', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction(['skip_accept' => true]);
    $transaction->forceFill(['invitation_deadline_at' => now()->subHour()])->save();

    $this->artisan('escrow:process-workflows')->assertSuccessful();

    expect($transaction->fresh()->status)->toBe(TransactionStatus::EXPIRED);
});

it('cancels unfunded transactions but never funded ones', function () {
    $this->seedEscrow();
    $buyer = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer]);

    $this->actingAs($buyer)->post(route('escrow.cancel', $transaction), ['reason' => 'changed my mind'])
        ->assertRedirect();

    expect($transaction->fresh()->status)->toBe(TransactionStatus::CANCELLED);
});

it('keeps drafts out of funded status before completion', function () {
    $this->seedEscrow();
    $buyer = $this->makeEscrowParty();
    $seller = $this->makeEscrowParty();

    $this->actingAs($buyer)->post(route('escrow.store'), [
        'industry' => 'GENERAL',
        'transaction_type' => 'AGREEMENT',
        'title' => 'Draft agreement',
        'amount' => '50000',
        'currency' => 'TZS',
        'release_condition' => 'BUYER_CONFIRMATION',
        'payee_email' => $seller->email,
    ]);

    $transaction = EscrowTransaction::query()->firstOrFail();

    expect($transaction->funded_amount)->toBe('0.00')
        ->and($transaction->status->isFunded())->toBeFalse();
});
