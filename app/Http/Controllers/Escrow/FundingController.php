<?php

declare(strict_types=1);

namespace App\Http\Controllers\Escrow;

use App\Http\Controllers\Controller;
use App\Models\Escrow\EscrowTransaction;
use App\Models\Escrow\TransactionFunding;
use App\Services\Escrow\FundingService;
use App\Services\Payments\ProviderManager;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FundingController extends Controller
{
    public function __construct(
        private readonly FundingService $funding,
        private readonly ProviderManager $providers,
    ) {}

    public function initiate(Request $request, EscrowTransaction $transaction): RedirectResponse
    {
        $validated = $request->validate([
            'provider_code' => ['required', 'string', 'max:32'],
            'amount' => ['nullable', 'numeric', 'min:1'],
        ]);

        try {
            $attempt = $this->funding->initiate(
                $transaction,
                $request->user(),
                $validated['provider_code'],
                isset($validated['amount']) ? number_format((float) $validated['amount'], 2, '.', '') : null,
            );
        } catch (DomainException $e) {
            return back()->withErrors(['provider_code' => $e->getMessage()]);
        }

        return back()->with('status', 'Payment initiated: '.($attempt->initiation_payload['instructions'] ?? 'follow the provider instructions to complete payment.'));
    }

    public function confirm(Request $request, EscrowTransaction $transaction, TransactionFunding $funding): RedirectResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $attempt = $funding->paymentAttempt;

        if ($attempt === null) {
            return back()->withErrors(['reason' => 'This funding record has no payment attempt to confirm.']);
        }

        $this->funding->confirmManually($attempt, $request->user(), $validated['reason']);

        return back()->with('status', 'Payment confirmed and escrow funded.');
    }
}
