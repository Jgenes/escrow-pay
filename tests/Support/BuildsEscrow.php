<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\PartyRole;
use App\Enums\PartyStatus;
use App\Models\Escrow\EscrowTransaction;
use App\Models\User;
use App\Services\Escrow\FundingService;
use App\Services\Escrow\ReleaseService;
use App\Services\Escrow\TransactionService;
use Database\Seeders\EscrowTemplateSeeder;
use Database\Seeders\EscrowWorkflowSeeder;
use Database\Seeders\PaymentProviderSeeder;
use Illuminate\Support\Str;

trait BuildsEscrow
{
    protected function seedEscrow(): void
    {
        $this->seed(EscrowTemplateSeeder::class);
        $this->seed(PaymentProviderSeeder::class);
        $this->seed(EscrowWorkflowSeeder::class);
    }

    protected function makeEscrowParty(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'nida_verified_at' => now(),
        ], $attributes));
    }

    /**
     * Full happy-path setup: transaction created by the buyer, seller
     * invited and accepted -> status AWAITING_FUNDING.
     */
    protected function makeTransaction(array $overrides = []): EscrowTransaction
    {
        $buyer = $overrides['buyer'] ?? $this->makeEscrowParty();
        $seller = $overrides['seller'] ?? $this->makeEscrowParty();

        $transaction = app(TransactionService::class)->create([
            'industry' => $overrides['industry'] ?? 'FREELANCING',
            'template_code' => $overrides['template_code'] ?? null,
            'transaction_type' => $overrides['transaction_type'] ?? 'SERVICE',
            'title' => $overrides['title'] ?? 'Test escrow engagement',
            'description' => $overrides['description'] ?? 'Deliver the agreed work.',
            'amount' => $overrides['amount'] ?? '100000.00',
            'currency' => $overrides['currency'] ?? 'TZS',
            'release_condition' => $overrides['release_condition'] ?? 'BUYER_CONFIRMATION',
            'allow_partial_release' => $overrides['allow_partial_release'] ?? true,
            'allow_partial_funding' => $overrides['allow_partial_funding'] ?? false,
            'allow_auto_release' => $overrides['allow_auto_release'] ?? false,
            'payer_user_id' => (int) $buyer->id,
            'payees' => $overrides['payees'] ?? [[
                'user_id' => (int) $seller->id,
                'distribution_share' => $overrides['payee_share'] ?? 100,
            ]],
            'milestones' => $overrides['milestones'] ?? [],
            'funding_deadline_at' => $overrides['funding_deadline_at'] ?? null,
            'delivery_deadline_at' => $overrides['delivery_deadline_at'] ?? null,
        ], $buyer);

        $transaction->setRelation('buyer', $buyer)->setRelation('seller', $seller);

        $service = app(TransactionService::class);

        if (! ($overrides['draft'] ?? false)) {
            $service->sendInvitations($transaction->fresh(), $buyer);
        }

        if (! ($overrides['skip_accept'] ?? false) && ! ($overrides['draft'] ?? false)) {
            $service->accept($transaction->fresh(), $seller);
        }

        return $transaction->fresh();
    }

    /**
     * Fund through the sandbox provider exactly as production would:
     * payment initiation + signed provider webhook confirmation.
     */
    protected function fundTransaction(EscrowTransaction $transaction, ?string $amount = null, ?User $payer = null): EscrowTransaction
    {
        $payer = $payer ?? User::query()->find((int) $transaction->created_by);

        $attempt = app(FundingService::class)->initiate(
            $transaction->fresh(),
            $payer,
            'sandbox',
            $amount,
        );

        $this->sendSandboxWebhook($attempt->provider_reference, (string) $attempt->amount, $attempt->currency);

        return $transaction->fresh();
    }

    protected function sendSandboxWebhook(string $reference, string $amount, string $currency = 'TZS', ?string $eventId = null): \Illuminate\Testing\TestResponse
    {
        $payload = json_encode([
            'event' => 'payment.confirmed',
            'event_id' => $eventId ?? 'evt_'.Str::uuid(),
            'reference' => $reference,
            'amount' => $amount,
            'currency' => $currency,
        ]);

        $signature = hash_hmac('sha256', $payload, (string) config('escrow.providers.sandbox.webhook_secret'));

        return $this->call(
            'POST',
            route('webhooks.payments', ['provider' => 'sandbox']),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_SIGNATURE' => $signature,
            ],
            $payload,
        );
    }

    protected function createApiToken(User $user, ?array $abilities = null): string
    {
        $plain = 'alp_'.Str::random(48);

        $user->apiTokens()->create([
            'name' => 'test-token',
            'token_hash' => hash('sha256', $plain),
            'last_four' => substr($plain, -4),
            'abilities' => $abilities === null ? null : implode(',', $abilities),
        ]);

        return $plain;
    }
}
