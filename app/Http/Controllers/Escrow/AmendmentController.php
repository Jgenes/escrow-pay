<?php

declare(strict_types=1);

namespace App\Http\Controllers\Escrow;

use App\Http\Controllers\Controller;
use App\Models\Escrow\EscrowTransaction;
use App\Models\Escrow\TransactionAmendment;
use App\Services\Escrow\TransactionService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AmendmentController extends Controller
{
    public function __construct(private readonly TransactionService $transactions) {}

    public function store(Request $request, EscrowTransaction $transaction): RedirectResponse
    {
        $validated = $request->validate([
            'field' => ['required', 'in:amount,description,terms,funding_deadline_at,delivery_deadline_at,release_condition'],
            'new_value' => ['required', 'string', 'max:5000'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $changeSet = [$validated['field'] => $validated['new_value']];

        $amendment = $this->transactions->requestAmendment($transaction, $request->user(), $changeSet, $validated['reason']);

        return back()->with('status', 'Amendment #'.$amendment->id.' requested. The opposing party must approve it.');
    }

    public function approve(Request $request, EscrowTransaction $transaction, TransactionAmendment $amendment): RedirectResponse
    {
        abort_unless((int) $amendment->escrow_transaction_id === (int) $transaction->id, 404);

        try {
            $this->transactions->approveAmendment($amendment, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors(['amendment' => $e->getMessage()]);
        }

        return back()->with('status', 'Amendment approved and applied.');
    }

    public function reject(Request $request, EscrowTransaction $transaction, TransactionAmendment $amendment): RedirectResponse
    {
        abort_unless((int) $amendment->escrow_transaction_id === (int) $transaction->id, 404);

        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        $this->transactions->rejectAmendment($amendment, $request->user(), $validated['reason']);

        return back()->with('status', 'Amendment rejected.');
    }
}
