<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Payments\ProviderNotConfiguredException;
use App\Services\Payments\WebhookProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Payment provider callbacks. Public route, but every payload is
 * signature-verified and processed idempotently by WebhookProcessor.
 */
class WebhookController extends Controller
{
    public function __construct(private readonly WebhookProcessor $processor) {}

    public function store(Request $request, string $provider): JsonResponse
    {
        $raw = $request->getContent();
        $signature = $request->headers->get('X-Signature')
            ?? $request->headers->get('X-Pesapal-Signature')
            ?? $request->headers->get('Stripe-Signature');

        try {
            $result = $this->processor->handle($provider, $raw, $signature);
        } catch (ProviderNotConfiguredException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 503);
        }

        $status = match ($result['status']) {
            'processed' => 200,
            'duplicate', 'ignored' => 200,
            'rejected' => 401,
            default => 422,
        };

        return response()->json(['success' => $result['status'] === 'processed', 'message' => $result['message']], $status);
    }
}
