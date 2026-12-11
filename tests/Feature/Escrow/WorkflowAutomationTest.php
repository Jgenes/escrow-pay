<?php

declare(strict_types=1);

use App\Enums\PlatformRole;
use App\Enums\TransactionStatus;
use App\Models\Escrow\WorkflowExecution;
use App\Models\Escrow\WorkflowRule;
use App\Services\Escrow\WorkflowEngine;
use Illuminate\Support\Facades\Notification;

function workflowRule(string $trigger, string $code): WorkflowRule
{
    return WorkflowRule::query()->firstOrCreate(
        ['code' => $code],
        [
            'name' => ucfirst(str_replace('_', ' ', strtolower($trigger))),
            'trigger_type' => $trigger,
            'conditions' => [],
            'actions' => [],
            'is_active' => true,
        ],
    );
}

it('expires invitations past their deadline exactly once', function () {
    $this->seedEscrow();
    $admin = $this->makeEscrowParty(['role' => PlatformRole::SUPER_ADMIN]);
    $rule = workflowRule('INVITATION_EXPIRED', 'INVITATION_EXPIRY');

    $transaction = $this->makeTransaction(['skip_accept' => true]);
    $transaction->forceFill(['invitation_deadline_at' => now()->subHour()])->save();

    $engine = app(WorkflowEngine::class);
    expect($engine->processDue($admin))->toBe(1)
        ->and($transaction->fresh()->status)->toBe(TransactionStatus::EXPIRED);

    // Second run must not repeat the action (idempotent executions).
    expect($engine->processDue($admin))->toBe(0)
        ->and(WorkflowExecution::query()->count())->toBe(1);
});

it('expires unfunded transactions past the funding deadline', function () {
    $this->seedEscrow();
    $admin = $this->makeEscrowParty(['role' => PlatformRole::SUPER_ADMIN]);
    workflowRule('FUNDING_DEADLINE_PASSED', 'FUNDING_EXPIRY');

    $transaction = $this->makeTransaction();
    $transaction->forceFill(['funding_deadline_at' => now()->subHour()])->save();

    app(WorkflowEngine::class)->processDue($admin);

    expect($transaction->fresh()->status)->toBe(TransactionStatus::EXPIRED);
});

it('holds partially funded transactions instead of expiring held money', function () {
    $this->seedEscrow();
    $admin = $this->makeEscrowParty(['role' => PlatformRole::SUPER_ADMIN]);
    workflowRule('FUNDING_DEADLINE_PASSED', 'FUNDING_EXPIRY');

    $transaction = $this->makeTransaction(['allow_partial_funding' => true]);
    $this->fundTransaction($transaction, '40000.00');
    $transaction->fresh()->forceFill(['funding_deadline_at' => now()->subHour()])->save();

    app(WorkflowEngine::class)->processDue($admin);

    expect($transaction->fresh()->status)->toBe(TransactionStatus::ON_HOLD)
        ->and((string) $transaction->fresh()->funded_amount)->toBe('40000.00');
});

it('auto-releases held funds after the review period using distribution shares', function () {
    config(['escrow.release.allow_auto_release_after_review' => true]);
    $this->seedEscrow();
    $admin = $this->makeEscrowParty(['role' => PlatformRole::SUPER_ADMIN]);
    workflowRule('REVIEW_PERIOD_EXPIRED', 'REVIEW_AUTO_RELEASE');

    $buyer = $this->makeEscrowParty();
    $sellerA = $this->makeEscrowParty();
    $sellerB = $this->makeEscrowParty();

    $transaction = $this->makeTransaction([
        'buyer' => $buyer,
        'seller' => $sellerA,
        'allow_auto_release' => true,
        'payees' => [
            ['user_id' => (int) $sellerA->id, 'distribution_share' => '60.00'],
            ['user_id' => (int) $sellerB->id, 'distribution_share' => '40.00'],
        ],
    ]);
    app(\App\Services\Escrow\TransactionService::class)->accept($transaction->fresh(), $sellerB);
    $this->fundTransaction($transaction->fresh());
    $transaction->fresh()->forceFill(['review_period_ends_at' => now()->subHour()])->save();

    app(WorkflowEngine::class)->processDue($admin);

    $transaction = $transaction->fresh();
    expect((string) $transaction->released_amount)->toBe('100000.00')
        ->and($transaction->status)->toBe(TransactionStatus::COMPLETED);

    $releases = $transaction->releases()->get();
    expect((string) $releases->firstWhere('payee_user_id', $sellerA->id)->amount)->toBe('60000.00')
        ->and((string) $releases->firstWhere('payee_user_id', $sellerB->id)->amount)->toBe('40000.00');
});

it('never auto-releases while a dispute is active', function () {
    config(['escrow.release.allow_auto_release_after_review' => true]);
    $this->seedEscrow();
    $admin = $this->makeEscrowParty(['role' => PlatformRole::SUPER_ADMIN]);
    workflowRule('REVIEW_PERIOD_EXPIRED', 'REVIEW_AUTO_RELEASE');

    $transaction = $this->makeTransaction(['allow_auto_release' => true]);
    $this->fundTransaction($transaction);
    $seller = $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user;

    app(\App\Services\Escrow\DisputeService::class)->open($transaction->fresh(), $seller, 'OTHER', 'Blocked auto release.');
    $transaction->fresh()->forceFill(['review_period_ends_at' => now()->subHour()])->save();

    app(WorkflowEngine::class)->processDue($admin);

    // Disputed transactions are excluded from automation entirely: nothing is paid out.
    expect((string) $transaction->fresh()->released_amount)->toBe('0.00')
        ->and(WorkflowExecution::query()->where('status', 'SUCCESS')->count())->toBe(0);
});

it('skips auto-release while a risk review is pending', function () {
    config(['escrow.release.allow_auto_release_after_review' => true]);
    $this->seedEscrow();
    $admin = $this->makeEscrowParty(['role' => PlatformRole::SUPER_ADMIN]);
    workflowRule('REVIEW_PERIOD_EXPIRED', 'REVIEW_AUTO_RELEASE');

    $transaction = $this->makeTransaction(['allow_auto_release' => true]);
    $this->fundTransaction($transaction);
    $transaction->fresh()->forceFill(['review_period_ends_at' => now()->subHour()])->save();

    \App\Models\Escrow\RiskAssessment::query()->create([
        'escrow_transaction_id' => $transaction->id,
        'level' => 'HIGH',
        'score' => 75,
        'status' => 'REVIEW',
        'rules' => ['manual_review'],
    ]);

    app(WorkflowEngine::class)->processDue($admin);

    expect((string) $transaction->fresh()->released_amount)->toBe('0.00');

    $execution = WorkflowExecution::query()->firstOrFail();
    expect($execution->status)->toBe('SKIPPED');
});

it('sends deadline reminders to every party', function () {
    Notification::fake();
    $this->seedEscrow();
    workflowRule('DEADLINE_REMINDER', 'DEADLINE_REMINDER');

    $transaction = $this->makeTransaction();
    $transaction->forceFill(['delivery_deadline_at' => now()->addHours(12)])->save();

    app(WorkflowEngine::class)->processDue();

    $buyer = $transaction->fresh()->creator;
    Notification::assertSentTo($buyer, \App\Notifications\TransactionStatusChanged::class);
});

it('runs through the scheduled command and reports processed items', function () {
    $this->seedEscrow();
    $admin = $this->makeEscrowParty(['role' => PlatformRole::SUPER_ADMIN]);
    workflowRule('FUNDING_DEADLINE_PASSED', 'FUNDING_EXPIRY');

    $transaction = $this->makeTransaction();
    $transaction->forceFill(['funding_deadline_at' => now()->subHour()])->save();

    $this->artisan('escrow:process-workflows')
        ->expectsOutputToContain('processed')
        ->assertSuccessful();

    expect($transaction->fresh()->status)->toBe(TransactionStatus::EXPIRED);
});
