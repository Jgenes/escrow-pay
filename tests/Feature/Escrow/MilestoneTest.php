<?php

declare(strict_types=1);

use App\Enums\MilestoneStatus;
use App\Enums\TransactionStatus;
use App\Models\Escrow\TransactionAttachment;
use App\Services\Escrow\MilestoneService;
use App\Services\Escrow\ReleaseService;

function milestoneTransaction(): \App\Models\Escrow\EscrowTransaction
{
    test()->seedEscrow();

    return test()->makeTransaction([
        'amount' => '90000.00',
        'milestones' => [
            ['name' => 'Design', 'amount' => '30000.00', 'description' => 'Design package'],
            ['name' => 'Build', 'amount' => '40000.00', 'description' => 'Implementation'],
            ['name' => 'Launch', 'amount' => '20000.00', 'description' => 'Go live'],
        ],
    ]);
}

it('creates milestones with amounts that sum to the transaction total', function () {
    $transaction = milestoneTransaction();

    expect($transaction->milestones()->count())->toBe(3)
        ->and($transaction->status)->toBe(TransactionStatus::AWAITING_FUNDING);
});

it('rejects milestone sets whose amounts do not sum to the transaction amount', function () {
    $this->seedEscrow();

    expect(fn () => $this->makeTransaction([
        'amount' => '100000.00',
        'milestones' => [
            ['name' => 'A', 'amount' => '30000.00'],
            ['name' => 'B', 'amount' => '30000.00'],
        ],
    ]))->toThrow(DomainException::class, 'add up');
});

it('submits milestone work with evidence and moves the transaction to review', function () {
    $transaction = milestoneTransaction();
    $this->fundTransaction($transaction);

    $seller = $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user;
    $milestone = $transaction->fresh()->milestones()->first();

    $file = \Illuminate\Http\UploadedFile::fake()->create('deliverable.pdf', 120, 'application/pdf');

    app(MilestoneService::class)->submit($milestone, $seller, [$file], 'Initial design attached');

    $milestone->refresh();
    expect($milestone->status)->toBe(MilestoneStatus::SUBMITTED)
        ->and($milestone->submitted_at)->not->toBeNull()
        ->and(TransactionAttachment::query()->count())->toBe(1)
        ->and($transaction->fresh()->status)->toBe(TransactionStatus::EVIDENCE_SUBMITTED);
});

it('approves milestones and releases their amounts independently', function () {
    $transaction = milestoneTransaction();
    $buyer = $transaction->creator;
    $this->fundTransaction($transaction);

    $seller = $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user;
    $milestones = $transaction->fresh()->milestones();
    $first = $milestones->first();

    app(MilestoneService::class)->submit($first, $seller, [], 'ready');
    app(MilestoneService::class)->approve($first->refresh(), $buyer, 'looks good');

    expect($first->refresh()->status)->toBe(MilestoneStatus::APPROVED);

    app(ReleaseService::class)->release($transaction->fresh(), '30000.00', (int) $seller->id, $buyer, $first->id, 'milestone 1 release');

    $first->refresh();
    expect((string) $first->released_amount)->toBe('30000.00')
        ->and($first->status)->toBe(MilestoneStatus::RELEASED)
        ->and((string) $transaction->fresh()->released_amount)->toBe('30000.00');
});

it('requests revisions and returns the transaction to revision state', function () {
    $transaction = milestoneTransaction();
    $buyer = $transaction->creator;
    $this->fundTransaction($transaction);

    $seller = $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user;
    $milestone = $transaction->fresh()->milestones()->first();

    app(MilestoneService::class)->submit($milestone, $seller, [], 'draft');
    app(MilestoneService::class)->requestRevision($milestone->refresh(), $buyer, 'Colours do not match the brand');

    expect($milestone->refresh()->status)->toBe(MilestoneStatus::REVISION_REQUESTED)
        ->and($transaction->fresh()->status)->toBe(TransactionStatus::REVISION_REQUESTED);
});

it('does not allow the delivering party to approve its own work', function () {
    $transaction = milestoneTransaction();
    $this->fundTransaction($transaction);

    $seller = $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user;
    $milestone = $transaction->fresh()->milestones()->first();

    app(MilestoneService::class)->submit($milestone, $seller, [], 'self approved?');

    expect(fn () => app(MilestoneService::class)->approve($milestone->refresh(), $seller))
        ->toThrow(DomainException::class, 'paying party');
});

it('moves to release pending once every milestone is approved', function () {
    $transaction = milestoneTransaction();
    $buyer = $transaction->creator;
    $this->fundTransaction($transaction);

    $seller = $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user;
    $service = app(MilestoneService::class);

    foreach ($transaction->fresh()->milestones as $milestone) {
        $service->submit($milestone, $seller, [], 'done');
        $service->approve($milestone->refresh(), $buyer);
    }

    expect($transaction->fresh()->status)->toBe(TransactionStatus::RELEASE_PENDING);
});
