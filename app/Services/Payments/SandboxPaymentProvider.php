<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Models\Escrow\PaymentAttempt;
use App\Services\Payments\Contracts\PaymentProviderInterface;
use Illuminate\Support\Str;

/**
 * Development/testing gateway. It is the only adapter that can confirm
 * funds without external credentials, and it is disabled in production
 * unless explicitly enabled. Confirmations only happen through signed
 * webhooks (HMAC-SHA256) or explicit test tooling — never silently.
 */
class SandboxPaymentProvider implements PaymentProviderInterface
{
    public function code(): string
    {
        return 'sandbox';
    }

    public function initiate(PaymentAttempt $attempt): array
    {
        $reference = 'SBX-'.Str::upper(Str::random(12));

        return [
            'provider_reference' => $reference,
            'status' => 'PENDING',
            'instructions' => sprintf(
                'Sandbox payment of %s %s initiated. Confirm it by sending a signed sandbox webhook for reference %s.',
                $attempt->amount,
                $attempt->currency,
                $reference,
            ),
        ];
    }

    public function verify(PaymentAttempt $attempt): array
    {
        // Sandbox payments settle only via webhook; verification reads
        // the attempt state that the webhook processor wrote.
        if ($attempt->status === \App\Enums\PaymentAttemptStatus::SUCCESS) {
            return ['status' => 'SUCCESS', 'provider_reference' => $attempt->provider_reference, 'raw' => ['source' => 'sandbox']];
        }

        return ['status' => 'PENDING', 'provider_reference' => $attempt->provider_reference, 'raw' => ['source' => 'sandbox']];
    }

    public function refund(string $providerReference, string $amount, string $currency, string $reason): array
    {
        return [
            'provider_reference' => $providerReference,
            'refund_reference' => 'SBX-RF-'.Str::upper(Str::random(10)),
            'status' => 'COMPLETED',
            'raw' => ['source' => 'sandbox', 'reason' => $reason],
        ];
    }

    public function verifyWebhookSignature(string $rawPayload, ?string $signature): bool
    {
        if ($signature === null || $signature === '') {
            return false;
        }

        $secret = (string) config('escrow.providers.sandbox.webhook_secret');
        $expected = hash_hmac('sha256', $rawPayload, $secret);

        return hash_equals($expected, $signature);
    }

    public function parseWebhook(array $payload): array
    {
        $type = match ($payload['event'] ?? null) {
            'payment.confirmed' => 'payment.confirmed',
            'payment.failed' => 'payment.failed',
            'refund.completed' => 'refund.completed',
            default => 'unknown',
        };

        return [
            'event_id' => (string) ($payload['event_id'] ?? Str::uuid()),
            'type' => $type,
            'provider_reference' => isset($payload['reference']) ? (string) $payload['reference'] : null,
            'amount' => isset($payload['amount']) ? number_format((float) $payload['amount'], 2, '.', '') : null,
            'currency' => isset($payload['currency']) ? strtoupper((string) $payload['currency']) : null,
            'raw' => $payload,
        ];
    }
}
