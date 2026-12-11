<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Models\Escrow\PaymentAttempt;

/**
 * Pesapal payment adapter.
 *
 * Integration contract (see docs/payment-providers.md for the full gap
 * analysis): this adapter shapes real API requests for Pesapal and
 * refuses to run without provisioned credentials. It never fabricates
 * payment results — until credentials and provider certification are in
 * place, fund flows run exclusively through the sandbox adapter.
 */
class PesapalPaymentProvider extends HttpPaymentProvider
{
    public function code(): string
    {
        return 'pesapal';
    }

    protected function requiredCredentials(): array
    {
        return [
            'PESAPAL_CONSUMER_KEY',
            'PESAPAL_CONSUMER_SECRET',
            'PESAPAL_BASE_URL',        ];
    }

    protected function credentials(): array
    {
        return (array) config('escrow.providers.pesapal');
    }

    protected function initiateEndpoint(PaymentAttempt $attempt): array
    {
        $config = $this->credentials();

        return [
            'method' => 'POST',
            'url' => rtrim((string) $config['base_url'], '/').'/payments',
            'headers' => $this->authHeaders() + ['Content-Type' => 'application/json'],
            'body' => $this->initiateRequest($attempt),
        ];
    }

    protected function initiateRequest(PaymentAttempt $attempt): array
    {
        return [
            'reference' => $attempt->idempotency_key,
            'amount' => (string) $attempt->amount,
            'currency' => $attempt->currency,
            'description' => 'Escrow funding '.($attempt->escrow_transaction_id ?? ''),
            'callback_url' => route('webhooks.payments', ['provider' => 'pesapal']),
        ];
    }

    protected function authHeaders(): array
    {
        $config = $this->credentials();
        $token = (string) ($config['consumer_key'] ?? $config['api_key'] ?? $config['client_id'] ?? $config['secret_key'] ?? '');

        return ['Accept' => 'application/json', 'Authorization' => 'Bearer '.$token];
    }
}
