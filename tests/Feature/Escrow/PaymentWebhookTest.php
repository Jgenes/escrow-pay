<?php

declare(strict_types=1);

use App\Models\Escrow\PaymentAttempt;
use App\Models\Escrow\PaymentWebhook;
use App\Services\Escrow\FundingService;

it('rejects webhooks with an invalid signature', function () {
    $this->seedEscrow();

    $response = $this->call(
        'POST',
        route('webhooks.payments', ['provider' => 'sandbox']),
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => 'bad-signature'],
        json_encode(['event' => 'payment.confirmed', 'event_id' => 'evt-1', 'reference' => 'SBX-X', 'amount' => '10.00', 'currency' => 'TZS']),
    );

    $response->assertStatus(401);
    expect(PaymentWebhook::query()->count())->toBe(0);
});

it('rejects webhooks without any signature', function () {
    $this->seedEscrow();

    $this->call(
        'POST',
        route('webhooks.payments', ['provider' => 'sandbox']),
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'application/json'],
        json_encode(['event' => 'payment.confirmed', 'event_id' => 'evt-2', 'reference' => 'SBX-X']),
    )->assertStatus(401);
});

it('fails webhooks referencing unknown payment references without touching balances', function () {
    $this->seedEscrow();

    $this->sendSandboxWebhook('SBX-UNKNOWN-REF', '5000.00')->assertJson(['success' => false]);

    $webhook = PaymentWebhook::query()->firstOrFail();
    expect($webhook->status)->toBe('FAILED');
});

it('records each webhook exactly once in the payment_webhooks table', function () {
    $this->seedEscrow();
    $transaction = $this->makeTransaction();
    $buyer = $transaction->creator;
    $attempt = app(FundingService::class)->initiate($transaction, $buyer, 'sandbox');

    $this->sendSandboxWebhook($attempt->provider_reference, (string) $attempt->amount, 'TZS', 'evt-unique-1');
    $this->sendSandboxWebhook($attempt->provider_reference, (string) $attempt->amount, 'TZS', 'evt-unique-1');

    expect(PaymentWebhook::query()->where('event_id', 'evt-unique-1')->count())->toBe(1);
});

it('refuses real provider adapters without credentials instead of faking results', function () {
    $this->seedEscrow();

    $response = $this->postJson(route('api.escrow.transactions.fund', ['transaction' => 1]), [
        'provider_code' => 'pesapal',
    ]);

    // Unauthenticated first: token required.
    $response->assertStatus(401);

    $user = $this->makeEscrowParty();
    $token = $this->createApiToken($user);
    $transaction = $this->makeTransaction(['buyer' => $user]);
    $buyer = $transaction->creator;

    $response = $this->withHeaders(['Authorization' => 'Bearer '.$token])
        ->postJson(route('api.escrow.transactions.fund', $transaction), [
            'provider_code' => 'pesapal',
        ]);

    expect($response->getStatusCode())->toBe(503)
        ->and($response->json('message'))->toContain('pesapal');
});
