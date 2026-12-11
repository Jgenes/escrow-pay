<?php

declare(strict_types=1);

use App\Enums\PlatformRole;
use App\Enums\TransactionStatus;
use Illuminate\Support\Facades\Schema;

it('completes state transitions even when notifications cannot be recorded', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $admin = $this->makeEscrowParty(['role' => PlatformRole::SUPER_ADMIN]);

    // Simulate a broken notification channel: the store is gone, so notify() throws.
    Schema::drop('notifications');

    $transaction = app(\App\Services\Escrow\TransactionLifecycle::class)->transition(
        $transaction->fresh(),
        TransactionStatus::ON_HOLD,
        $admin,
        'Hold while we investigate.',
    );

    expect($transaction->status)->toBe(TransactionStatus::ON_HOLD)
        ->and(\App\Models\Escrow\AuditLog::query()
            ->where('action', 'escrow.transaction.status.ON_HOLD')
            ->exists())->toBeTrue();
});

it('sends invitations even when a notification cannot be recorded', function () {
    $this->seedEscrow();
    $buyer = $this->makeEscrowParty();
    $seller = $this->makeEscrowParty();

    Schema::drop('notifications');

    $transaction = $this->makeTransaction([
        'buyer' => $buyer,
        'seller' => $seller,
        'draft' => true,
    ]);

    $transaction = app(\App\Services\Escrow\TransactionService::class)->sendInvitations($transaction->fresh(), $buyer);

    expect($transaction->status)->toBe(TransactionStatus::INVITATION_PENDING)
        ->and($transaction->parties()->where('status', 'INVITED')->count())->toBeGreaterThan(0);
});
