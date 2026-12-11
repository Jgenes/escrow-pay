<?php

declare(strict_types=1);

namespace App\Services\Payments\Contracts;

use App\Models\Escrow\PaymentAttempt;

/**
 * Modular payment provider contract. Escrow business logic never
 * couples to a single gateway: every adapter implements this interface
 * and only server-side verification can confirm funds.
 */
interface PaymentProviderInterface
{
    public function code(): string;

    /**
     * Begin collecting a payment. Returns provider instructions
     * (redirect URL, control number, USSD push reference, ...).
     *
     * @return array<string, mixed>
     */
    public function initiate(PaymentAttempt $attempt): array;

    /**
     * Server-side status verification against the provider. A payment
     * is only funded when this returns a confirmed result.
     *
     * @return array{status: 'SUCCESS'|'PENDING'|'FAILED', provider_reference: ?string, raw: array<string, mixed>}
     */
    public function verify(PaymentAttempt $attempt): array;

    /**
     * Initiate a refund through the provider.
     *
     * @return array<string, mixed>
     */
    public function refund(string $providerReference, string $amount, string $currency, string $reason): array;

    /**
     * Verify an inbound webhook signature. Unverified callbacks are
     * never trusted for financial state changes.
     */
    public function verifyWebhookSignature(string $rawPayload, ?string $signature): bool;

    /**
     * Normalize a provider webhook into a platform event.
     *
     * @return array{event_id: string, type: 'payment.confirmed'|'payment.failed'|'refund.completed'|'unknown', provider_reference: ?string, amount: ?string, currency: ?string, raw: array<string, mixed>}
     */
    public function parseWebhook(array $payload): array;
}
