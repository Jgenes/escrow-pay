<?php

declare(strict_types=1);

use App\Models\Escrow\EscrowTransaction;
use App\Models\User;

function wizardPayload(array $overrides = []): array
{
    return array_merge([
        'industry' => 'FREELANCING',
        'transaction_type' => 'SERVICE',
        'title' => 'Wizard engagement',
        'description' => 'Created through the public wizard.',
        'amount' => '100000.00',
        'currency' => 'TZS',
        'release_condition' => 'BUYER_CONFIRMATION',
        'payee_email' => 'seller@example.test',
    ], $overrides);
}

it('returns a form error instead of a 500 when milestones do not add up', function () {
    $this->seedEscrow();
    $creator = $this->makeEscrowParty();
    $this->makeEscrowParty(['email' => 'seller@example.test']);

    $response = $this->actingAs($creator)->from(route('escrow.create'))->post(route('escrow.store'), wizardPayload([
        'milestones' => [
            ['name' => 'Design', 'amount' => '30.00'],
            ['name' => 'Build', 'amount' => '40.00'],
            ['name' => 'Launch', 'amount' => '30.00'],
        ],
    ]));

    $response->assertRedirect(route('escrow.create'))
        ->assertSessionHasErrors('milestones');

    expect(escrowTransactionCount())->toBe(0);
});

it('returns a field error instead of a 404 for an unknown payee email', function () {
    $this->seedEscrow();
    $creator = $this->makeEscrowParty();

    $response = $this->actingAs($creator)->from(route('escrow.create'))->post(route('escrow.store'), wizardPayload([
        'payee_email' => 'nobody@example.test',
    ]));

    $response->assertRedirect(route('escrow.create'))
        ->assertSessionHasErrors('payee_email');

    expect(escrowTransactionCount())->toBe(0);
});

it('accepts zero-amount checkpoint milestones', function () {
    $this->seedEscrow();
    $creator = $this->makeEscrowParty();
    $this->makeEscrowParty(['email' => 'seller@example.test']);

    $response = $this->actingAs($creator)->post(route('escrow.store'), wizardPayload([
        'milestones' => [
            ['name' => 'Order confirmed', 'amount' => '60000.00'],
            ['name' => 'Delivery verified', 'amount' => '40000.00'],
            ['name' => 'Quality checkpoint', 'amount' => '0.00'],
        ],
    ]));

    $transaction = EscrowTransaction::query()->firstOrFail();
    $response->assertRedirect(route('escrow.show', $transaction));

    expect($transaction->milestones()->count())->toBe(3);
});

it('ignores blank milestone rows so a single-step deal can be created', function () {
    $this->seedEscrow();
    $creator = $this->makeEscrowParty();
    $this->makeEscrowParty(['email' => 'seller@example.test']);

    $response = $this->actingAs($creator)->post(route('escrow.store'), wizardPayload([
        'milestones' => [
            ['name' => '', 'amount' => ''],
        ],
    ]));

    $transaction = EscrowTransaction::query()->firstOrFail();
    $response->assertRedirect(route('escrow.show', $transaction))
        ->assertSessionHas('status');

    expect($transaction->milestones()->count())->toBe(0);
});

it('creates a transaction when milestones add up exactly', function () {
    $this->seedEscrow();
    $creator = $this->makeEscrowParty();
    $this->makeEscrowParty(['email' => 'seller@example.test']);

    $response = $this->actingAs($creator)->post(route('escrow.store'), wizardPayload([
        'milestones' => [
            ['name' => 'Design', 'amount' => '30000.00'],
            ['name' => 'Build', 'amount' => '70000.00'],
        ],
    ]));

    $transaction = EscrowTransaction::query()->firstOrFail();
    $response->assertRedirect(route('escrow.show', $transaction))
        ->assertSessionHas('status');

    expect((string) $transaction->amount)->toBe('100000.00')
        ->and($transaction->milestones()->count())->toBe(2);
});

it('turns remaining business rules into form errors too', function () {
    $this->seedEscrow();
    $creator = $this->makeEscrowParty();
    $this->makeEscrowParty(['email' => 'seller@example.test']);

    // KES passes request validation but is refused by the currency rule.
    $response = $this->actingAs($creator)->from(route('escrow.create'))->post(route('escrow.store'), wizardPayload([
        'currency' => 'KES',
    ]));

    $response->assertRedirect(route('escrow.create'))
        ->assertSessionHasErrors('form');

    expect(escrowTransactionCount())->toBe(0);
});

function escrowTransactionCount(): int
{
    return EscrowTransaction::query()->count();
}
