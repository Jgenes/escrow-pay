<?php

declare(strict_types=1);

it('replaces the timeline tab with a lifecycle card and a full-timeline modal', function () {
    $buyer = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer]);

    $this->actingAs($buyer)->get(route('escrow.show', $transaction))
        ->assertOk()
        ->assertDontSee('data-tab="timeline"', false)
        ->assertSee('Transaction lifecycle')
        ->assertSee('Recorded events and confirmations for this agreement')
        ->assertSee('View full timeline')
        ->assertSee('id="timeline-modal"', false)
        ->assertSee('id="open-timeline-modal"', false);
});

it('shows the transaction lifecycle events on the overview card', function () {
    $buyer = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer]);

    $response = $this->actingAs($buyer)->get(route('escrow.show', $transaction));

    $response->assertOk();

    // Creation + invitation + acceptance events are visible in the card.
    $response->assertSee('Transaction created')
        ->assertSee('All parties accepted the agreement');
});

it('moves funding into a deposit-style modal instead of inline lanes', function () {
    $buyer = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer]);
    \App\Models\DemoWallet::query()->updateOrCreate(['user_id' => $buyer->id], ['balance' => 200000]);

    $this->actingAs($buyer)->get(route('escrow.show', $transaction))
        ->assertOk()
        ->assertSee('id="fund-modal"', false)
        ->assertSee('id="open-fund-modal"', false)
        ->assertSee('Airlipa Wallet')
        ->assertSee('Mobile money')
        ->assertSee('Bank deposit')
        ->assertSee('Supported mobile money')
        ->assertSee('Supported banks')
        ->assertSee('deposit-providers/mpesa.png', false)
        ->assertSee('deposit-providers/mixx-by-yas.png', false)
        ->assertSee('deposit-providers/airtel.svg', false)
        ->assertSee('deposit-providers/selcom.png', false)
        ->assertSee('deposit-providers/crdb.svg', false)
        ->assertSee('fund/wallet', false)
        ->assertSee('fund/bank', false)
        ->assertSee('data-fund-tab="wallet"', false)
        ->assertSee('data-fund-tab="mobile"', false)
        ->assertSee('data-fund-tab="bank"', false)
        ->assertDontSee('Transfer from wallet')
        ->assertDontSee('Pay with mobile money')
        ->assertDontSee('Start bank transfer');
});

it('keeps the real funding forms wired to the funding routes', function () {
    $buyer = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer]);
    \App\Models\DemoWallet::query()->updateOrCreate(['user_id' => $buyer->id], ['balance' => 200000]);

    $response = $this->actingAs($buyer)->get(route('escrow.show', $transaction));
    $response->assertOk();

    // The modal buttons are not decoration: each pane posts to its real route.
    $response->assertSee(route('escrow.fund.wallet', $transaction), false)
        ->assertSee(route('escrow.fund.bank', $transaction), false)
        ->assertSee('fund-provider-code', false);
});
