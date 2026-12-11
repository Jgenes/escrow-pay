<?php

declare(strict_types=1);

namespace App\Http\Controllers\Escrow;

use App\Http\Controllers\Controller;
use App\Models\Escrow\EscrowTransaction;
use App\Services\Escrow\RefundService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RefundController extends Controller
{
    public function __construct(private readonly RefundService $refunds) {}

    public function store(Request $request, EscrowTransaction $transaction): RedirectResponse
    {
        $isParty = $transaction->parties()->where('user_id', $request->user()->id)->exists() || $request->user()->isStaff();
        abort_unless($isParty, 403, 'Only transaction parties or platform staff may refund funds.');

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $refund = $this->refunds->refund(
                $transaction,
                number_format((float) $validated['amount'], 2, '.', ''),
                $request->user(),
                $validated['reason'],
            );
        } catch (DomainException $e) {
            return back()->withErrors(['amount' => $e->getMessage()]);
        }

        return back()->with('status', sprintf('%s %s refunded to the paying party.', $refund->currency, $refund->amount));
    }
}
