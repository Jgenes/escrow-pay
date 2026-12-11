<?php

declare(strict_types=1);

use App\Models\Escrow\ContractShare;

it('requires a login to create a share link', function () {
    $transaction = $this->makeTransaction();

    $this->post(route('escrow.share.store', $transaction))->assertRedirect(route('login'));
});

it('blocks non-parties from creating or revoking share links', function () {
    $transaction = $this->makeTransaction();
    $outsider = $this->makeEscrowParty();

    $this->actingAs($outsider)->post(route('escrow.share.store', $transaction))->assertForbidden();
    $this->actingAs($outsider)->post(route('escrow.share.revoke', $transaction))->assertForbidden();

    expect(ContractShare::query()->where('transaction_id', $transaction->id)->count())->toBe(0);
});

it('creates a share link for a party and audits it', function () {
    $buyer = $this->makeEscrowParty(['email' => 'buyer@example.test']);
    $seller = $this->makeEscrowParty(['email' => 'seller@example.test']);
    $transaction = $this->makeTransaction(['buyer' => $buyer, 'seller' => $seller]);

    $response = $this->actingAs($buyer)->postJson(route('escrow.share.store', $transaction));
    $response->assertOk()->assertJsonPath('success', true);
    expect($response->json('data.share_url'))->toContain('/contract/');

    $share = ContractShare::query()->where('transaction_id', $transaction->id)->first();
    expect($share)->not->toBeNull()
        ->and($share->token)->toHaveLength(64)
        ->and((int) $share->created_by)->toBe((int) $buyer->id)
        ->and($share->isActive())->toBeTrue();

    $this->assertDatabaseHas('audit_logs', [
        'action' => 'escrow.contract_share.created',
        'auditable_id' => $share->id,
    ]);
});

it('reuses the active link instead of minting new tokens', function () {
    $buyer = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer]);

    $first = $this->actingAs($buyer)->postJson(route('escrow.share.store', $transaction))->json('data.share_url');
    $second = $this->actingAs($buyer)->postJson(route('escrow.share.store', $transaction))->json('data.share_url');

    expect($second)->toBe($first);
    expect(ContractShare::query()->where('transaction_id', $transaction->id)->count())->toBe(1);
});

it('falls back to a redirect when the share form is posted without javascript', function () {
    $buyer = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer]);

    $response = $this->actingAs($buyer)->post(route('escrow.share.store', $transaction));
    $response->assertRedirect(route('escrow.show', $transaction));
    $response->assertSessionHas('share_url');

    expect(ContractShare::query()->where('transaction_id', $transaction->id)->count())->toBe(1);
});

it('renders the share button and channel sheet on the transaction page', function () {
    $buyer = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer]);

    $this->actingAs($buyer)->get(route('escrow.show', $transaction))
        ->assertOk()
        ->assertSee('Share the contract link')
        ->assertSee('share-whatsapp', false)
        ->assertSee('share-sms', false)
        ->assertSee('share-email', false)
        ->assertSee('share-qr-btn', false)
        ->assertSee('share-copy-btn', false)
        ->assertSee('share-revoke-form', false);
});

it('serves a read-only contract summary to link holders', function () {
    $buyer = $this->makeEscrowParty(['email' => 'buyer@example.test']);
    $seller = $this->makeEscrowParty(['email' => 'seller@example.test']);
    $transaction = $this->makeTransaction([
        'buyer' => $buyer,
        'seller' => $seller,
        'milestones' => [
            ['name' => 'Design sign-off', 'amount' => '40000.00'],
            ['name' => 'Final delivery', 'amount' => '60000.00'],
        ],
    ]);

    $this->actingAs($buyer)->postJson(route('escrow.share.store', $transaction));
    $share = ContractShare::query()->where('transaction_id', $transaction->id)->firstOrFail();

    $this->get($share->shareUrl())
        ->assertOk()
        ->assertSee('Test escrow engagement')
        ->assertSee('TZS')
        ->assertSee('100,000.00')
        ->assertSee('Design sign-off')
        ->assertSee('Final delivery')
        ->assertSee('Deliver the agreed work.')
        ->assertSee('Read-only contract view')
        ->assertDontSee('<form', false)
        ->assertDontSee('Release funds')
        ->assertDontSee('Initiate payment')
        ->assertDontSee('Open dispute');
});

it('masks party contact details on the public page', function () {
    $buyer = $this->makeEscrowParty(['email' => 'buyer@example.test']);
    $seller = $this->makeEscrowParty(['email' => 'seller@example.test']);
    $transaction = $this->makeTransaction(['buyer' => $buyer, 'seller' => $seller]);

    $this->actingAs($buyer)->postJson(route('escrow.share.store', $transaction));
    $share = ContractShare::query()->where('transaction_id', $transaction->id)->firstOrFail();

    $this->get($share->shareUrl())
        ->assertOk()
        ->assertSee('b***@example.test')
        ->assertSee('s***@example.test')
        ->assertDontSee('buyer@example.test')
        ->assertDontSee('seller@example.test');
});

it('revokes the link, audits it, and blocks further access', function () {
    $buyer = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer]);

    $this->actingAs($buyer)->postJson(route('escrow.share.store', $transaction));
    $share = ContractShare::query()->where('transaction_id', $transaction->id)->firstOrFail();
    $url = $share->shareUrl();

    $this->actingAs($buyer)->postJson(route('escrow.share.revoke', $transaction))
        ->assertOk()
        ->assertJsonPath('success', true);

    expect($share->refresh()->revoked_at)->not->toBeNull();
    $this->assertDatabaseHas('audit_logs', [
        'action' => 'escrow.contract_share.revoked',
        'auditable_id' => $share->id,
    ]);

    $this->get($url)->assertNotFound()->assertSee('no longer available');
});

it('rejects expired links with a friendly 404 page', function () {
    $buyer = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer]);

    $this->actingAs($buyer)->postJson(route('escrow.share.store', $transaction));
    $share = ContractShare::query()->where('transaction_id', $transaction->id)->firstOrFail();
    $share->forceFill(['expires_at' => now()->subDay()])->save();

    $this->get($share->shareUrl())->assertNotFound()->assertSee('no longer available');
});

it('counts and audits public views', function () {
    $buyer = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer]);

    $this->actingAs($buyer)->postJson(route('escrow.share.store', $transaction));
    $share = ContractShare::query()->where('transaction_id', $transaction->id)->firstOrFail();

    $this->get($share->shareUrl())->assertOk();
    $this->get($share->shareUrl())->assertOk();

    expect($share->refresh()->view_count)->toBe(2)
        ->and($share->last_viewed_at)->not->toBeNull();

    $this->assertDatabaseHas('audit_logs', ['action' => 'escrow.contract_share.viewed']);
});
