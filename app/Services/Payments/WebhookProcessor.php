<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Enums\FundingStatus;
use App\Enums\PaymentAttemptStatus;
use App\Models\Escrow\PaymentAttempt;
use App\Models\Escrow\PaymentWebhook;
use App\Services\Escrow\AuditLogger;
use App\Services\Escrow\FundingService;
use Illuminate\Support\Facades\DB;

/**
 * Trust boundary for provider callbacks. A webhook is only acted upon
 * when: (1) the signature verifies, (2) the event id is new (duplicates
 * are recorded and ignored), and (3) the referenced payment attempt is
 * found. Financial effects are delegated to FundingService which
 * re-validates everything under database locking.
 */
class WebhookProcessor
{
    public function __construct(
        private readonly ProviderManager $providers,
        private readonly FundingService $funding,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return array{status: string, message: string}
     */
    public function handle(string $providerCode, string $rawPayload, ?string $signature): array
    {
        $provider = $this->providers->driver($providerCode);

        if (! $provider->verifyWebhookSignature($rawPayload, $signature)) {
            $this->audit->log('escrow.webhook.rejected', null, null, ['provider' => $providerCode], 'Invalid signature');
            return ['status' => 'rejected', 'message' => 'Invalid webhook signature.'];
        }

        $payload = json_decode($rawPayload, true);
        if (! is_array($payload)) {
            return ['status' => 'rejected', 'message' => 'Malformed payload.'];
        }

        $event = $provider->parseWebhook($payload);

        // Idempotency: every event id is processed at most once.
        try {
            $webhook = PaymentWebhook::query()->create([
                'provider_code' => $providerCode,
                'event_id' => $event['event_id'],
                'signature' => $signature,
                'payload' => $payload,
                'status' => 'RECEIVED',
            ]);
        } catch (\Illuminate\Database\QueryException) {
            $existing = PaymentWebhook::query()
                ->where('provider_code', $providerCode)
                ->where('event_id', $event['event_id'])
                ->first();

            return [
                'status' => 'duplicate',
                'message' => 'Event '.$event['event_id'].' was already processed as '.($existing?->status ?? 'unknown').'.',
            ];
        }

        try {
            $result = DB::transaction(function () use ($webhook, $event, $providerCode) {
                switch ($event['type']) {
                    case 'payment.confirmed':
                        return $this->handlePaymentConfirmed($webhook, $event, $providerCode);
                    case 'payment.failed':
                        return $this->handlePaymentFailed($webhook, $event);
                    case 'refund.completed':
                        $webhook->update(['status' => 'PROCESSED', 'processed_at' => now()]);
                        return ['status' => 'processed', 'message' => 'Refund completion recorded.'];
                    default:
                        $webhook->update(['status' => 'IGNORED', 'processed_at' => now(), 'error' => 'Unknown event type']);
                        return ['status' => 'ignored', 'message' => 'Unknown event type.'];
                }
            });
        } catch (\Throwable $e) {
            $webhook->update(['status' => 'FAILED', 'error' => $e->getMessage(), 'processed_at' => now()]);
            return ['status' => 'failed', 'message' => $e->getMessage()];
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $event
     * @return array{status: string, message: string}
     */
    private function handlePaymentConfirmed(PaymentWebhook $webhook, array $event, string $providerCode): array
    {
        $attempt = PaymentAttempt::query()
            ->where('provider_code', $providerCode)
            ->where('provider_reference', $event['provider_reference'])
            ->first();

        if ($attempt === null) {
            $webhook->update(['status' => 'FAILED', 'error' => 'Unknown provider reference '.$event['provider_reference'], 'processed_at' => now()]);
            return ['status' => 'failed', 'message' => 'Unknown payment reference.'];
        }

        if ($attempt->status === PaymentAttemptStatus::SUCCESS) {
            $webhook->update(['status' => 'DUPLICATE', 'processed_at' => now(), 'error' => 'Attempt already confirmed']);
            return ['status' => 'duplicate', 'message' => 'Payment already confirmed.'];
        }

        if ($event['amount'] !== null && bccomp((string) $event['amount'], (string) $attempt->amount, 2) !== 0) {
            $webhook->update(['status' => 'FAILED', 'error' => 'Amount mismatch', 'processed_at' => now()]);
            return ['status' => 'failed', 'message' => 'Webhook amount does not match the payment attempt.'];
        }

        $attempt->update([
            'status' => PaymentAttemptStatus::SUCCESS,
            'confirmed_at' => now(),
            'verification_payload' => $event['raw'],
        ]);

        $funding = $this->funding->confirmAttempt($attempt, FundingStatus::CONFIRMED);

        $webhook->update(['status' => 'PROCESSED', 'processed_at' => now()]);

        $this->audit->log('escrow.webhook.processed', $attempt, null, ['funding_id' => $funding->id, 'event_id' => $event['event_id']]);

        return ['status' => 'processed', 'message' => 'Payment confirmed and escrow funding recorded.'];
    }

    /**
     * @param array<string, mixed> $event
     * @return array{status: string, message: string}
     */
    private function handlePaymentFailed(PaymentWebhook $webhook, array $event): array
    {
        $attempt = PaymentAttempt::query()
            ->where('provider_reference', $event['provider_reference'])
            ->first();

        $attempt?->update([
            'status' => PaymentAttemptStatus::FAILED,
            'failure_reason' => 'Provider reported failure via webhook '.$event['event_id'],
        ]);

        $webhook->update(['status' => 'PROCESSED', 'processed_at' => now()]);

        return ['status' => 'processed', 'message' => 'Payment failure recorded.'];
    }
}
