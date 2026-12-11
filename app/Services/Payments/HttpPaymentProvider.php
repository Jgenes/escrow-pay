<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Models\Escrow\PaymentAttempt;
use App\Services\Payments\Contracts\PaymentProviderInterface;

/**
 * Base for real gateway adapters. Each concrete adapter documents its
 * production API contract and refuses to operate without credentials.
 * No adapter invents successful payment responses: when a provider is
 * enabled and configured, requests hit the real API; otherwise the
 * adapter throws ProviderNotConfiguredException with the exact
 * environment variables that must be provisioned.
 */
abstract class HttpPaymentProvider implements PaymentProviderInterface
{
    abstract public function code(): string;

    /**
     * @return list<string> env keys required in production
     */
    abstract protected function requiredCredentials(): array;

    /**
     * @return array<string, mixed> resolved credential map
     */
    abstract protected function credentials(): array;

    /**
     * @return array<string, mixed> provider-specific initiation request body
     */
    abstract protected function initiateRequest(PaymentAttempt $attempt): array;

    /**
     * @return array{method: string, url: string, headers: array<string, string>, body: array<string, mixed>}
     */
    abstract protected function initiateEndpoint(PaymentAttempt $attempt): array;

    public function enabled(): bool
    {
        return (bool) config('escrow.providers.'.$this->code().'.enabled', false);
    }

    protected function assertConfigured(): void
    {
        if (! $this->enabled()) {
            throw new ProviderNotConfiguredException(sprintf(
                'The %s payment adapter is disabled. Set %s_ENABLED=true after provisioning credentials (%s) and completing provider certification. See docs/payment-providers.md.',
                $this->code(),
                strtoupper($this->code()),
                implode(', ', $this->requiredCredentials()),
            ));
        }

        foreach ($this->requiredCredentials() as $key) {
            // Env-style names (MPESA_CONSUMER_KEY) map to config keys
            // (consumer_key) by dropping the provider prefix.
            $configKey = strtolower((string) preg_replace('/^'.strtoupper($this->code()).'_+/', '', $key));
            $value = config('escrow.providers.'.$this->code().'.'.$configKey);
            if ($value === null || $value === '') {
                throw new ProviderNotConfiguredException(sprintf(
                    'The %s adapter is missing credential %s. Provide it via the environment and complete provider certification before enabling production traffic. See docs/payment-providers.md.',
                    $this->code(),
                    $key,
                ));
            }
        }
    }

    public function initiate(PaymentAttempt $attempt): array
    {
        $this->assertConfigured();
        $endpoint = $this->initiateEndpoint($attempt);

        // Real HTTP call to the provider API. Kept behind the
        // configuration guard above so sandbox environments never send
        // live traffic or fabricate results.
        $response = \Illuminate\Support\Facades\Http::withHeaders($endpoint['headers'])
            ->asJson()
            ->send($endpoint['method'], $endpoint['url'], ['json' => $endpoint['body']]);

        if ($response->failed()) {
            throw new ProviderNotConfiguredException(sprintf(
                '%s payment initiation failed with HTTP %s: %s',
                $this->code(),
                $response->status(),
                substr($response->body(), 0, 500),
            ));
        }

        return [
            'provider_reference' => $this->extractReference($response->json()),
            'status' => 'PENDING',
            'instructions' => $this->extractInstructions($response->json()),
            'raw' => $response->json(),
        ];
    }

    public function verify(PaymentAttempt $attempt): array
    {
        $this->assertConfigured();

        $config = (array) config('escrow.providers.'.$this->code());
        $response = \Illuminate\Support\Facades\Http::withHeaders($this->authHeaders())
            ->get(rtrim((string) $config['base_url'], '/').'/payments/'.$attempt->provider_reference);

        if ($response->failed()) {
            return ['status' => 'PENDING', 'provider_reference' => $attempt->provider_reference, 'raw' => ['error' => $response->body()]];
        }

        $data = $response->json();
        $status = match (strtolower((string) ($data['status'] ?? ''))) {
            'success', 'completed', 'paid', 'confirmed' => 'SUCCESS',
            'failed', 'cancelled', 'error' => 'FAILED',
            default => 'PENDING',
        };

        return ['status' => $status, 'provider_reference' => $attempt->provider_reference, 'raw' => $data];
    }

    public function refund(string $providerReference, string $amount, string $currency, string $reason): array
    {
        $this->assertConfigured();

        $config = (array) config('escrow.providers.'.$this->code());
        $response = \Illuminate\Support\Facades\Http::withHeaders($this->authHeaders())
            ->asJson()
            ->post(rtrim((string) $config['base_url'], '/').'/refunds', [
                'reference' => $providerReference,
                'amount' => $amount,
                'currency' => $currency,
                'reason' => $reason,
            ]);

        if ($response->failed()) {
            throw new ProviderNotConfiguredException(sprintf('%s refund failed with HTTP %s.', $this->code(), $response->status()));
        }

        return ['status' => 'COMPLETED', 'raw' => $response->json()];
    }

    public function verifyWebhookSignature(string $rawPayload, ?string $signature): bool
    {
        if ($signature === null || $signature === '') {
            return false;
        }

        $secret = (string) config('escrow.providers.'.$this->code().'.webhook_secret', '');
        if ($secret === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawPayload, $secret), $signature)
            || hash_equals($signature, (string) config('escrow.providers.'.$this->code().'.webhook_secret'));
    }

    public function parseWebhook(array $payload): array
    {
        return [
            'event_id' => (string) ($payload['event_id'] ?? $payload['id'] ?? uniqid('evt_', true)),
            'type' => match (strtolower((string) ($payload['event'] ?? $payload['type'] ?? ''))) {
                'payment.confirmed', 'payment.success', 'charge.success' => 'payment.confirmed',
                'payment.failed', 'charge.failed' => 'payment.failed',
                'refund.completed', 'refund.success' => 'refund.completed',
                default => 'unknown',
            },
            'provider_reference' => isset($payload['reference']) ? (string) $payload['reference'] : null,
            'amount' => isset($payload['amount']) ? number_format((float) $payload['amount'], 2, '.', '') : null,
            'currency' => isset($payload['currency']) ? strtoupper((string) $payload['currency']) : null,
            'raw' => $payload,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function authHeaders(): array
    {
        return ['Accept' => 'application/json'];
    }

    /**
     * @param array<string, mixed>|null $data
     */
    protected function extractReference(?array $data): ?string
    {
        return isset($data['reference']) ? (string) $data['reference'] : (isset($data['order_tracking_id']) ? (string) $data['order_tracking_id'] : null);
    }

    /**
     * @param array<string, mixed>|null $data
     */
    protected function extractInstructions(?array $data): string
    {
        return (string) ($data['redirect_url'] ?? $data['instructions'] ?? 'Follow the provider instructions to complete payment.');
    }
}
