<?php

declare(strict_types=1);

use App\Enums\PaymentAttemptStatus;
use App\Enums\TransactionStatus;
use App\Models\DemoWallet;
use App\Models\Escrow\PaymentAttempt;
use App\Models\Escrow\TransactionFunding;
use App\Services\Escrow\LedgerService;
use App\Services\Escrow\RefundService;

function walletOf(int $userId, int $balance): DemoWallet
{
    return DemoWallet::query()->updateOrCreate(['user_id' => $userId], ['balance' => $balance]);
}

function walletBalance(int $userId): int
{
    return (int) (DemoWallet::query()->where('user_id', $userId)->value('balance') ?? 0);
}

it('funds escrow from the Airlipa Wallet and secures the money', function () {
    $buyer = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer, 'amount' => '100000.00']);
    walletOf((int) $buyer->id, 200000);

    $this->actingAs($buyer)->post(route('escrow.fund.wallet', $transaction))
        ->assertSessionHas('status');

    $transaction->refresh();
    expect((string) $transaction->funded_amount)->toBe('100000.00')
        ->and($transaction->status)->toBe(TransactionStatus::IN_PROGRESS);

    $funding = TransactionFunding::query()->where('escrow_transaction_id', $transaction->id)->firstOrFail();
    expect($funding->source)->toBe('WALLET');

    expect(walletBalance((int) $buyer->id))->toBe(100000);

    $ledger = app(LedgerService::class);
    expect($ledger->balance('WALLET_LIABILITY', 'TZS', $transaction))->toBe('100000.00')
        ->and($ledger->balance('ESCROW_LIABILITY', 'TZS', $transaction))->toBe('-100000.00');

    $this->assertDatabaseHas('audit_logs', ['action' => 'escrow.funding.confirmed']);
});

it('rejects wallet funding when the wallet balance is insufficient', function () {
    $buyer = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer]);
    walletOf((int) $buyer->id, 5000);

    $this->actingAs($buyer)->post(route('escrow.fund.wallet', $transaction))
        ->assertSessionHasErrors('form');

    expect((string) $transaction->fresh()->funded_amount)->toBe('0.00')
        ->and(walletBalance((int) $buyer->id))->toBe(5000);
});

it('refuses wallet funding for non-TZS escrow', function () {
    $buyer = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer, 'currency' => 'USD']);
    walletOf((int) $buyer->id, 200000);

    $this->actingAs($buyer)->post(route('escrow.fund.wallet', $transaction))
        ->assertSessionHasErrors('form');

    expect((string) $transaction->fresh()->funded_amount)->toBe('0.00');
});

it('refuses fractional wallet amounts', function () {
    $buyer = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer, 'allow_partial_funding' => true]);
    walletOf((int) $buyer->id, 200000);

    $this->actingAs($buyer)->post(route('escrow.fund.wallet', $transaction), ['amount' => '50000.50'])
        ->assertSessionHasErrors('form');

    expect((string) $transaction->fresh()->funded_amount)->toBe('0.00')
        ->and(walletBalance((int) $buyer->id))->toBe(200000);
});

it('allows partial wallet funding only when the transaction permits it', function () {
    $buyer = $this->makeEscrowParty();
    $blocked = $this->makeTransaction(['buyer' => $buyer, 'allow_partial_funding' => false]);
    walletOf((int) $buyer->id, 200000);

    $this->actingAs($buyer)->post(route('escrow.fund.wallet', $blocked), ['amount' => '40000'])
        ->assertSessionHasErrors('form');
    expect((string) $blocked->fresh()->funded_amount)->toBe('0.00');

    $allowed = $this->makeTransaction(['buyer' => $buyer, 'allow_partial_funding' => true]);
    $this->actingAs($buyer)->post(route('escrow.fund.wallet', $allowed), ['amount' => '40000'])
        ->assertSessionHas('status');

    $allowed->refresh();
    expect((string) $allowed->funded_amount)->toBe('40000.00')
        ->and($allowed->status)->toBe(TransactionStatus::PAYMENT_PROCESSING);
});

it('only lets the paying party fund from the wallet', function () {
    $buyer = $this->makeEscrowParty();
    $seller = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer, 'seller' => $seller]);
    walletOf((int) $seller->id, 200000);

    $this->actingAs($seller)->post(route('escrow.fund.wallet', $transaction))
        ->assertSessionHasErrors('form');

    expect((string) $transaction->fresh()->funded_amount)->toBe('0.00')
        ->and(walletBalance((int) $seller->id))->toBe(200000);
});

it('starts a bank transfer with a reference and funds it after finance confirmation', function () {
    $buyer = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer]);

    $this->actingAs($buyer)->post(route('escrow.fund.bank', $transaction))
        ->assertSessionHas('status');

    $attempt = PaymentAttempt::query()->where('escrow_transaction_id', $transaction->id)->firstOrFail();
    expect($attempt->provider_code)->toBe('bank_transfer')
        ->and($attempt->status)->toBe(PaymentAttemptStatus::PENDING)
        ->and((string) $attempt->provider_reference)->toStartWith('BNK-')
        ->and((string) $attempt->initiation_payload['instructions'])->toContain('BNK-');

    // Money is NOT escrowed yet — only after the bank credit is confirmed.
    expect((string) $transaction->fresh()->funded_amount)->toBe('0.00');

    $finance = $this->makeEscrowParty(['role' => 'FINANCE_ADMIN']);
    $this->actingAs($finance)->post(route('escrow.payments.confirm', [$transaction, $attempt]), [
        'reason' => 'Bank credit advice matched.',
    ])->assertSessionHas('status');

    $transaction->refresh();
    expect((string) $transaction->funded_amount)->toBe('100000.00')
        ->and($transaction->status)->toBe(TransactionStatus::IN_PROGRESS)
        ->and($attempt->refresh()->status)->toBe(PaymentAttemptStatus::SUCCESS);

    $funding = TransactionFunding::query()->where('payment_attempt_id', $attempt->id)->firstOrFail();
    expect($funding->source)->toBe('BANK');
});

it('blocks payment confirmation without the finance ability', function () {
    $buyer = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer]);

    $this->actingAs($buyer)->post(route('escrow.fund.bank', $transaction));
    $attempt = PaymentAttempt::query()->where('escrow_transaction_id', $transaction->id)->firstOrFail();

    $this->actingAs($buyer)->post(route('escrow.payments.confirm', [$transaction, $attempt]), [
        'reason' => 'let me in',
    ])->assertSessionHasErrors('form');

    expect($attempt->refresh()->status)->toBe(PaymentAttemptStatus::PENDING)
        ->and((string) $transaction->fresh()->funded_amount)->toBe('0.00');
});

it('sends the payer phone number to the mobile money provider', function () {
    config([
        'escrow.providers.mpesa.enabled' => true,
        'escrow.providers.mpesa.consumer_key' => 'k',
        'escrow.providers.mpesa.consumer_secret' => 's',
        'escrow.providers.mpesa.shortcode' => '12345',
        'escrow.providers.mpesa.base_url' => 'https://api.mpesa.test',
        'escrow.providers.mpesa.webhook_secret' => 'wh',
    ]);
    \Illuminate\Support\Facades\Http::fake([
        '*' => \Illuminate\Support\Facades\Http::response(['reference' => 'MPS-1', 'instructions' => 'Check your phone for the prompt.']),
    ]);

    $buyer = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer]);

    $this->actingAs($buyer)->post(route('escrow.fund', $transaction), [
        'provider_code' => 'mpesa',
        'phone' => '712345678',
    ])->assertSessionHas('status');

    \Illuminate\Support\Facades\Http::assertSent(function ($request) {
        return ($request['phone'] ?? null) === '712345678'
            && ($request['amount'] ?? null) === '100000.00';
    });

    $attempt = PaymentAttempt::query()->where('escrow_transaction_id', $transaction->id)->firstOrFail();
    expect($attempt->provider_code)->toBe('mpesa')
        ->and($attempt->provider_reference)->toBe('MPS-1')
        ->and($attempt->status)->toBe(PaymentAttemptStatus::PENDING);
});

it('explains what is missing when a mobile money gateway is not configured', function () {
    $buyer = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer]);

    $this->actingAs($buyer)->post(route('escrow.fund', $transaction), [
        'provider_code' => 'mpesa',
        'phone' => '712345678',
    ])->assertSessionHasErrors('provider_code');

    // The provider manager rejects unconfigured gateways before any
    // payment attempt is created — nothing dangles, nothing is faked.
    expect(PaymentAttempt::query()->where('escrow_transaction_id', $transaction->id)->count())->toBe(0)
        ->and((string) $transaction->fresh()->funded_amount)->toBe('0.00');
});

it('routes wallet-funded refunds back to the Airlipa Wallet', function () {
    $buyer = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer]);
    walletOf((int) $buyer->id, 200000);

    $this->actingAs($buyer)->post(route('escrow.fund.wallet', $transaction));
    expect(walletBalance((int) $buyer->id))->toBe(100000);

    app(RefundService::class)->refund($transaction->fresh(), '40000.00', $buyer, 'changed my mind');

    $transaction->refresh();
    expect((string) $transaction->refunded_amount)->toBe('40000.00')
        ->and(walletBalance((int) $buyer->id))->toBe(140000);

    $ledger = app(LedgerService::class);
    expect($ledger->balance('WALLET_LIABILITY', 'TZS', $transaction))->toBe('60000.00')
        ->and($ledger->balance('ESCROW_LIABILITY', 'TZS', $transaction))->toBe('-60000.00');
});

it('routes provider-funded refunds through payment clearing', function () {
    $buyer = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer]);
    walletOf((int) $buyer->id, 200000);

    $transaction = $this->fundTransaction($transaction); // sandbox provider + signed webhook

    app(RefundService::class)->refund($transaction->fresh(), '25000.00', $buyer, 'partial pullback');

    $ledger = app(LedgerService::class);
    expect($ledger->balance('PAYMENT_CLEARING', 'TZS', $transaction))->toBe('75000.00')
        ->and($ledger->balance('WALLET_LIABILITY', 'TZS', $transaction))->toBe('0.00')
        ->and(walletBalance((int) $buyer->id))->toBe(200000);
});

it('shows the wallet, mobile money and bank lanes on the transaction page', function () {
    $buyer = $this->makeEscrowParty();
    $transaction = $this->makeTransaction(['buyer' => $buyer]);
    walletOf((int) $buyer->id, 200000);

    $this->actingAs($buyer)->get(route('escrow.show', $transaction))
        ->assertOk()
        ->assertSee('Airlipa Wallet')
        ->assertSee('Transfer from wallet')
        ->assertSee('Mobile money')
        ->assertSee('Pay with mobile money')
        ->assertSee('Bank transfer')
        ->assertSee('Start bank transfer')
        ->assertSee('Payment attempts');
});
