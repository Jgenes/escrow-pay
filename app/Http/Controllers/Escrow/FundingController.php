<?php

declare(strict_types=1);

namespace App\Http\Controllers\Escrow;

use App\Http\Controllers\Controller;
use App\Models\Escrow\EscrowTransaction;
use App\Models\Escrow\PaymentAttempt;
use App\Models\Escrow\TransactionFunding;
use App\Services\Escrow\FundingService;
use App\Services\Payments\ProviderManager;
use App\Services\Payments\ProviderNotConfiguredException;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FundingController extends Controller
{
    public function __construct(
        private readonly FundingService $funding,
        private readonly ProviderManager $providers,
    ) {}

    /**
     * External payment rails: sandbox gateways, mobile money and bank
     * gateways resolved through the provider manager.
     */
    public function initiate(Request $request, EscrowTransaction $transaction): RedirectResponse
    {
        $validated = $request->validate([
            'provider_code' => ['required', 'string', 'max:32'],
            'amount' => ['nullable', 'numeric', 'min:1'],
            'phone' => ['nullable', 'string', 'regex:/^[67][0-9]{8}$/'],
        ], [
            'phone.regex' => 'Enter a valid Tanzanian mobile number (9 digits, e.g. 712345678).',
        ]);

        try {
            $attempt = $this->funding->initiate(
                $transaction,
                $request->user(),
                $validated['provider_code'],
                isset($validated['amount']) ? number_format((float) $validated['amount'], 2, '.', '') : null,
                null,
                ['phone' => $validated['phone'] ?? null],
            );
        } catch (ProviderNotConfiguredException|DomainException $e) {
            return back()->withErrors(['provider_code' => $e->getMessage()]);
        }

        return back()->with('status', 'Payment initiated: '.($attempt->initiation_payload['instructions'] ?? 'follow the provider instructions to complete payment.'));
    }

    /**
     * Instant transfer from the payer's Airlipa Wallet.
     */
    public function fundFromWallet(Request $request, EscrowTransaction $transaction): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['nullable', 'numeric', 'min:1'],
        ]);

        try {
            $funding = $this->funding->fundFromWallet(
                $transaction,
                $request->user(),
                isset($validated['amount']) ? number_format((float) $validated['amount'], 2, '.', '') : null,
            );
        } catch (DomainException $e) {
            return back()->withErrors(['form' => $e->getMessage()]);
        }

        return back()->with('status', sprintf(
            '%s %s transferred from your Airlipa Wallet and secured in escrow.',
            $funding->currency,
            number_format((float) $funding->amount, 2),
        ));
    }

    /**
     * Direct bank transfer to the escrow collection account; funded after
     * finance confirms the bank credit.
     */
    public function initiateBankTransfer(Request $request, EscrowTransaction $transaction): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['nullable', 'numeric', 'min:1'],
        ]);

        try {
            $attempt = $this->funding->initiateBankTransfer(
                $transaction,
                $request->user(),
                isset($validated['amount']) ? number_format((float) $validated['amount'], 2, '.', '') : null,
            );
        } catch (DomainException $e) {
            return back()->withErrors(['form' => $e->getMessage()]);
        }

        return back()->with('status', 'Bank transfer started: '.($attempt->initiation_payload['instructions'] ?? ''));
    }

    /**
     * Finance confirmation of an out-of-band payment (bank credit advice,
     * mobile money settlement). Restricted by escrow.funding.confirm.
     */
    public function confirmPayment(Request $request, EscrowTransaction $transaction, PaymentAttempt $payment): RedirectResponse
    {
        abort_unless((int) $payment->escrow_transaction_id === (int) $transaction->id, 404);

        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        try {
            $this->funding->confirmManually($payment, $request->user(), $validated['reason']);
        } catch (DomainException $e) {
            return back()->withErrors(['form' => $e->getMessage()]);
        }

        return back()->with('status', 'Payment confirmed and escrow funded.');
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
