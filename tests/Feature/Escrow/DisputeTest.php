<?php

declare(strict_types=1);

use App\Enums\DisputeStatus;
use App\Enums\PlatformRole;
use App\Enums\TransactionStatus;
use App\Models\Escrow\AuditLog;
use App\Services\Escrow\DisputeService;
use App\Services\Escrow\ReleaseService;
use Illuminate\Http\UploadedFile;

it('opens a dispute and freezes fund movement', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $buyer = $transaction->creator;
    $this->fundTransaction($transaction);

    $seller = $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user;

    $dispute = app(DisputeService::class)->open($transaction->fresh(), $seller, 'SERVICE_NOT_DELIVERED', 'The buyer went silent after funding.');

    $transaction = $transaction->fresh();
    expect($dispute->status)->toBe(DisputeStatus::OPEN)
        ->and($transaction->status)->toBe(TransactionStatus::DISPUTED)
        ->and($dispute->response_deadline_at)->not->toBeNull();

    expect(fn () => app(ReleaseService::class)->release($transaction, '5000.00', (int) $seller->id, $buyer))
        ->toThrow(DomainException::class, 'dispute');
});

it('accepts responses and evidence on an open dispute', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $this->fundTransaction($transaction);

    $seller = $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user;
    $buyer = $transaction->creator;

    $dispute = app(DisputeService::class)->open($transaction->fresh(), $seller, 'QUALITY_DISPUTE', 'Output quality is poor.');

    app(DisputeService::class)->respond($dispute, $buyer, 'Here is the approved brief and the delivered files.');
    $evidence = app(DisputeService::class)->submitEvidence(
        $dispute,
        $buyer,
        UploadedFile::fake()->create('brief.pdf', 64, 'application/pdf'),
        'Signed brief',
    );

    expect($evidence->document_name)->toBe('brief.pdf')
        ->and($dispute->fresh()->status)->toBe(DisputeStatus::EVIDENCE_REQUESTED);
});

it('filters the admin dispute register and links to the case review tab', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $this->fundTransaction($transaction);
    $seller = $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user;
    $dispute = app(DisputeService::class)->open(
        $transaction->fresh(),
        $seller,
        'QUALITY_DISPUTE',
        'The delivered work does not meet the agreed criteria.',
    );
    $admin = $this->makeEscrowParty(['role' => PlatformRole::SUPER_ADMIN]);

    $response = $this->actingAs($admin)->get(route('admin.escrow.disputes', [
        'search' => $transaction->reference,
        'status' => DisputeStatus::OPEN->value,
    ]));

    $response->assertOk()
        ->assertSee($transaction->reference)
        ->assertSee('1 case found')
        ->assertSee(route('escrow.show', $transaction).'?tab=dispute', false);

    $this->get(route('escrow.show', $transaction).'?tab=dispute')
        ->assertOk()
        ->assertSee($dispute->reason_code)
        ->assertSee('The delivered work does not meet the agreed criteria.');
});

it('assigns a dispute officer and tracks the investigation', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $this->fundTransaction($transaction);

    $seller = $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user;
    $officer = $this->makeEscrowParty(['role' => PlatformRole::DISPUTE_OFFICER]);
    $admin = $this->makeEscrowParty(['role' => PlatformRole::SUPER_ADMIN]);

    $dispute = app(DisputeService::class)->open($transaction->fresh(), $seller, 'OTHER', 'Unclear scope.');

    app(DisputeService::class)->assign($dispute, $officer, $admin);

    expect($dispute->fresh()->assigned_to)->toBe($officer->id)
        ->and($dispute->fresh()->status)->toBe(DisputeStatus::UNDER_REVIEW);
});

it('resolves a dispute by releasing funds to the seller', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $this->fundTransaction($transaction);

    $seller = $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user;
    $officer = $this->makeEscrowParty(['role' => PlatformRole::DISPUTE_OFFICER]);

    $dispute = app(DisputeService::class)->open($transaction->fresh(), $seller, 'MISUNDERSTANDING', 'Scope confusion.');

    app(DisputeService::class)->decide($dispute, $officer, 'RELEASE', 'Evidence shows the service was delivered.');

    $transaction = $transaction->fresh();
    expect($dispute->fresh()->status)->toBe(DisputeStatus::RESOLVED_RELEASE)
        ->and((string) $transaction->released_amount)->toBe('100000.00')
        ->and($transaction->status)->toBe(TransactionStatus::COMPLETED);
});

it('resolves a dispute by refunding the buyer', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $this->fundTransaction($transaction);

    $seller = $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user;
    $officer = $this->makeEscrowParty(['role' => PlatformRole::DISPUTE_OFFICER]);

    $dispute = app(DisputeService::class)->open($transaction->fresh(), $seller, 'SERVICE_NOT_DELIVERED', 'Nothing was delivered.');

    app(DisputeService::class)->decide($dispute, $officer, 'REFUND', 'No delivery evidence exists.');

    $transaction = $transaction->fresh();
    expect($dispute->fresh()->status)->toBe(DisputeStatus::RESOLVED_REFUND)
        ->and((string) $transaction->refunded_amount)->toBe('100000.00')
        ->and($transaction->status)->toBe(TransactionStatus::REFUNDED);
});

it('resolves a dispute with a validated split settlement', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $this->fundTransaction($transaction);

    $seller = $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user;
    $buyer = $transaction->creator;
    $officer = $this->makeEscrowParty(['role' => PlatformRole::DISPUTE_OFFICER]);

    $dispute = app(DisputeService::class)->open($transaction->fresh(), $seller, 'PARTIAL_DELIVERY', 'Half the scope was delivered.');

    app(DisputeService::class)->decide($dispute, $officer, 'SPLIT', 'Partial delivery verified.', [
        (string) $seller->id => '60000.00',
        (string) $buyer->id => '40000.00',
    ]);

    $transaction = $transaction->fresh();
    expect($dispute->fresh()->status)->toBe(DisputeStatus::RESOLVED_SPLIT)
        ->and((string) $transaction->released_amount)->toBe('60000.00')
        ->and((string) $transaction->refunded_amount)->toBe('40000.00')
        ->and($transaction->status)->toBe(TransactionStatus::COMPLETED);
});

it('rejects split settlements that do not match the available balance', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $this->fundTransaction($transaction);

    $seller = $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user;
    $officer = $this->makeEscrowParty(['role' => PlatformRole::DISPUTE_OFFICER]);

    $dispute = app(DisputeService::class)->open($transaction->fresh(), $seller, 'OTHER', 'Split mismatch.');

    expect(fn () => app(DisputeService::class)->decide($dispute, $officer, 'SPLIT', 'bad math', [
        (string) $seller->id => '10000.00',
    ]))->toThrow(DomainException::class, 'must equal');
});

it('records the reason, officer and audit record for every decision', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $this->fundTransaction($transaction);

    $seller = $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user;
    $officer = $this->makeEscrowParty(['role' => PlatformRole::DISPUTE_OFFICER]);

    $dispute = app(DisputeService::class)->open($transaction->fresh(), $seller, 'OTHER', 'Audit me.');

    app(DisputeService::class)->decide($dispute, $officer, 'REFUND', 'Buyer evidence was convincing.');

    expect($dispute->fresh()->resolved_by)->toBe($officer->id)
        ->and($dispute->fresh()->resolution)->toBe('Buyer evidence was convincing.');

    $audit = AuditLog::query()->where('action', 'escrow.dispute.resolved')->first();
    expect($audit)->not->toBeNull()
        ->and($audit->user_id)->toBe($officer->id);
});

it('only dispute officers can decide disputes', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $this->fundTransaction($transaction);

    $seller = $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user;
    $dispute = app(DisputeService::class)->open($transaction->fresh(), $seller, 'OTHER', 'Who decides?');

    expect(fn () => app(DisputeService::class)->decide($dispute, $transaction->creator, 'RELEASE', 'I decide myself'))
        ->toThrow(DomainException::class, 'dispute officer');
});

it('lets the opener withdraw a dispute and resumes the transaction', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $this->fundTransaction($transaction);

    $seller = $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user;
    $dispute = app(DisputeService::class)->open($transaction->fresh(), $seller, 'MISUNDERSTANDING', 'Talked it out.');

    app(DisputeService::class)->withdraw($dispute, $seller, 'Resolved between the parties.');

    expect($dispute->fresh()->status)->toBe(DisputeStatus::WITHDRAWN)
        ->and($transaction->fresh()->status)->toBe(TransactionStatus::IN_PROGRESS);
});

it('escalates disputes past the response deadline through the workflow engine', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $this->fundTransaction($transaction);

    $seller = $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user;
    $dispute = app(DisputeService::class)->open($transaction->fresh(), $seller, 'OTHER', 'Stale dispute.');

    $dispute->forceFill(['response_deadline_at' => now()->subHour()])->save();

    $this->artisan('escrow:process-workflows')->assertSuccessful();

    expect($dispute->fresh()->status)->toBe(DisputeStatus::ESCALATED);
});
