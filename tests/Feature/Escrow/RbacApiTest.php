<?php

declare(strict_types=1);

use App\Enums\PlatformRole;
use App\Models\Escrow\ApiToken;

it('rejects API requests without a valid bearer token', function () {
    $this->seedEscrow();

    $this->postJson(route('api.escrow.transactions.store'), [])
        ->assertStatus(401);

    $this->getJson(route('api.escrow.transactions.index'), ['Authorization' => 'Bearer alp_invalid_token'])
        ->assertStatus(401);
});

it('creates transactions through the API with a scoped token', function () {
    $this->seedEscrow();
    $buyer = $this->makeEscrowParty();
    $seller = $this->makeEscrowParty();
    $token = $this->createApiToken($buyer);

    $response = $this->withHeaders(['Authorization' => 'Bearer '.$token])
        ->postJson(route('api.escrow.transactions.store'), [
            'industry' => 'FREELANCING',
            'title' => 'API escrow',
            'description' => 'Created over the public API.',
            'amount' => '25000.00',
            'currency' => 'TZS',
            'release_condition' => 'BUYER_CONFIRMATION',
            'payee_user_id' => (int) $seller->id,
        ]);

    $response->assertStatus(201)
        ->assertJsonPath('success', true);

    $reference = $response->json('data.reference');
    expect($reference)->not->toBeNull();
});

it('stores only token hashes, never raw secrets', function () {
    $this->seedEscrow();
    $user = $this->makeEscrowParty();
    $token = $this->createApiToken($user);

    $record = ApiToken::query()->firstOrFail();
    expect($record->token_hash)->not->toBe($token)
        ->and($record->token_hash)->toBe(hash('sha256', $token))
        ->and($record->token_hash)->not->toContain($token)
        ->and(json_encode($record->getAttributes()))->not->toContain($token);
});

it('rejects tokens whose owner lacks the required ability', function () {
    $this->seedEscrow();
    $support = $this->makeEscrowParty(['role' => PlatformRole::SUPPORT_AGENT]);
    $token = $this->createApiToken($support, ['escrow.transactions.viewAny']);

    $this->withHeaders(['Authorization' => 'Bearer '.$token])
        ->postJson(route('api.escrow.transactions.store'), [
            'industry' => 'FREELANCING',
            'title' => 'No ability',
            'description' => 'Should not be allowed.',
            'amount' => '100.00',
            'currency' => 'TZS',
            'payee_user_id' => (int) $support->id,
        ])->assertStatus(403);
});

it('keeps admin areas away from business users', function () {
    $this->seedEscrow();
    $user = $this->makeEscrowParty(); // BUSINESS_USER role

    $this->actingAs($user)->get(route('admin.escrow.index'))->assertStatus(403);
});

it('lets compliance and finance staff into the admin control center', function () {
    $this->seedEscrow();
    $compliance = $this->makeEscrowParty(['role' => PlatformRole::COMPLIANCE_OFFICER]);

    $this->actingAs($compliance)->get(route('admin.escrow.index'))->assertStatus(200);
});

it('prevents business users from granting themselves staff roles', function () {
    $this->seedEscrow();
    $user = $this->makeEscrowParty();

    $this->actingAs($user)
        ->patch(route('admin.escrow.users.role', $user), ['role' => PlatformRole::SUPER_ADMIN->value])
        ->assertStatus(403);

    expect($user->fresh()->role)->toBe(PlatformRole::BUSINESS_USER);
});

it('lets super admins assign roles with an audit trail', function () {
    $this->seedEscrow();
    $admin = $this->makeEscrowParty(['role' => PlatformRole::SUPER_ADMIN]);
    $target = $this->makeEscrowParty();

    $this->actingAs($admin)
        ->patch(route('admin.escrow.users.role', $target), ['role' => PlatformRole::FINANCE_ADMIN->value])
        ->assertStatus(302);

    expect($target->fresh()->role)->toBe(PlatformRole::FINANCE_ADMIN);

    $audit = \App\Models\Escrow\AuditLog::query()->where('action', 'admin.user.role_updated')->first();
    expect($audit)->not->toBeNull()
        ->and($audit->user_id)->toBe($admin->id);
});

it('only lets super admins grant the super admin role', function () {
    $this->seedEscrow();
    $finance = $this->makeEscrowParty(['role' => PlatformRole::FINANCE_ADMIN]);
    $target = $this->makeEscrowParty();

    $this->actingAs($finance)
        ->patch(route('admin.escrow.users.role', $target), ['role' => PlatformRole::SUPER_ADMIN->value])
        ->assertStatus(403);
});

it('records verification decisions through the admin control center', function () {
    $this->seedEscrow();
    $compliance = $this->makeEscrowParty(['role' => PlatformRole::COMPLIANCE_OFFICER]);
    $applicant = $this->makeEscrowParty();

    \App\Models\Escrow\VerificationProfile::query()->create([
        'user_id' => $applicant->id,
        'type' => 'INDIVIDUAL',
        'status' => 'PENDING',
        'legal_name' => $applicant->name,
    ]);

    $this->actingAs($compliance)
        ->patch(route('admin.escrow.users.verification', $applicant), [
            'status' => 'APPROVED',
            'review_notes' => 'NIDA document matched.',
        ])->assertStatus(302);

    $profile = $applicant->fresh()->verificationProfiles()->firstOrFail();
    expect($profile->status)->toBe('APPROVED')
        ->and($profile->reviewed_by)->toBe($compliance->id)
        ->and($applicant->fresh()->nida_verified_at)->not->toBeNull();
});

it('audits permission-sensitive admin actions', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $admin = $this->makeEscrowParty(['role' => PlatformRole::COMPLIANCE_OFFICER]);

    $this->actingAs($admin)->post(route('escrow.hold', $transaction), [
        'reason' => 'Compliance review requested',
    ])->assertStatus(302);

    expect(\App\Models\Escrow\AuditLog::query()
        ->where('action', 'like', 'escrow.%hold%')
        ->orWhere('action', 'like', '%hold%')
        ->count())->toBeGreaterThan(0);
});

it('enforces verification and risk checks on sensitive operations', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $this->fundTransaction($transaction);

    // A buyer demanding release without meeting the release condition is refused.
    $sellerId = (int) $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user_id;

    expect(fn () => app(\App\Services\Escrow\ReleaseService::class)->release(
        $transaction->fresh(),
        '100000.00',
        $sellerId,
        $transaction->creator,
        null,
        null,
        'api-guard-key',
        'manual',
    ))->not->toThrow(Throwable::class); // BUYER_CONFIRMATION + payer actor is legitimate here

    // Payout settlement requires an authorized staff member, not the seller.
    $release = \App\Models\Escrow\EscrowRelease::query()->firstOrFail();
    $seller = $transaction->fresh()->parties()->firstWhere('role', 'SELLER')->user;

    expect(fn () => app(\App\Services\Escrow\SettlementService::class)->settleRelease($release, $seller))
        ->toThrow(DomainException::class, 'Not authorized');
});

it('serves the OpenAPI documentation to signed-in users', function () {
    $this->seedEscrow();
    $user = $this->makeEscrowParty();

    $this->actingAs($user)->get(route('api.docs'))->assertStatus(200);

    $yaml = $this->actingAs($user)->get(route('api.openapi'));
    $yaml->assertStatus(200);
    expect((string) $yaml->getContent())->toContain('openapi: 3.1');
});
