<?php

declare(strict_types=1);

namespace App\Http\Controllers\Escrow;

use App\Http\Controllers\Controller;
use App\Models\Escrow\EscrowTransaction;
use App\Models\Escrow\TransactionDispute;
use App\Services\Escrow\DisputeService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DisputeController extends Controller
{
    public function __construct(private readonly DisputeService $disputes) {}

    public function store(Request $request, EscrowTransaction $transaction): RedirectResponse
    {
        $validated = $request->validate([
            'reason_code' => ['required', 'string', 'max:64'],
            'explanation' => ['required', 'string', 'max:5000'],
        ]);

        try {
            $dispute = $this->disputes->open($transaction, $request->user(), $validated['reason_code'], $validated['explanation']);
        } catch (DomainException $e) {
            return back()->withErrors(['reason_code' => $e->getMessage()]);
        }

        return back()->with('status', 'Dispute #'.$dispute->id.' opened. Fund movement is frozen until it is resolved.');
    }

    public function respond(Request $request, EscrowTransaction $transaction, TransactionDispute $dispute): RedirectResponse
    {
        $this->assertSameTransaction($transaction, $dispute);
        $validated = $request->validate(['response' => ['required', 'string', 'max:5000']]);

        $this->disputes->respond($dispute, $request->user(), $validated['response']);

        return back()->with('status', 'Response recorded on dispute #'.$dispute->id.'.');
    }

    public function evidence(Request $request, EscrowTransaction $transaction, TransactionDispute $dispute): RedirectResponse
    {
        $this->assertSameTransaction($transaction, $dispute);
        $validated = $request->validate([
            'description' => ['nullable', 'string', 'max:1000'],
            'document' => ['required', 'file', 'max:'.(int) config('escrow.uploads.max_kilobytes')],
        ]);

        try {
            $this->disputes->submitEvidence($dispute, $request->user(), $request->file('document'), $validated['description'] ?? null);
        } catch (DomainException $e) {
            return back()->withErrors(['document' => $e->getMessage()]);
        }

        return back()->with('status', 'Evidence submitted for dispute #'.$dispute->id.'.');
    }

    public function assign(Request $request, EscrowTransaction $transaction, TransactionDispute $dispute): RedirectResponse
    {
        $this->assertSameTransaction($transaction, $dispute);
        $validated = $request->validate(['officer_id' => ['required', 'integer', 'exists:users,id']]);

        $officer = \App\Models\User::query()->findOrFail((int) $validated['officer_id']);

        try {
            $this->disputes->assign($dispute, $officer, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors(['officer_id' => $e->getMessage()]);
        }

        return back()->with('status', 'Dispute assigned to '.$officer->name.'.');
    }

    public function escalate(Request $request, EscrowTransaction $transaction, TransactionDispute $dispute): RedirectResponse
    {
        $this->assertSameTransaction($transaction, $dispute);
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        $this->disputes->escalate($dispute, $request->user(), $validated['reason']);

        return back()->with('status', 'Dispute #'.$dispute->id.' escalated.');
    }

    public function withdraw(Request $request, EscrowTransaction $transaction, TransactionDispute $dispute): RedirectResponse
    {
        $this->assertSameTransaction($transaction, $dispute);
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        try {
            $this->disputes->withdraw($dispute, $request->user(), $validated['reason']);
        } catch (DomainException $e) {
            return back()->withErrors(['reason' => $e->getMessage()]);
        }

        return back()->with('status', 'Dispute withdrawn.');
    }

    public function decide(Request $request, EscrowTransaction $transaction, TransactionDispute $dispute): RedirectResponse
    {
        $this->assertSameTransaction($transaction, $dispute);

        $validated = $request->validate([
            'resolution' => ['required', 'in:RELEASE,REFUND,SPLIT'],
            'reason' => ['required', 'string', 'max:2000'],
            'split' => ['nullable', 'array'],
            'split.*' => ['numeric', 'min:0'],
        ]);

        $split = [];
        foreach (($validated['split'] ?? []) as $userId => $amount) {
            if ((float) $amount > 0) {
                $split[(int) $userId] = number_format((float) $amount, 2, '.', '');
            }
        }

        try {
            $this->disputes->decide($dispute, $request->user(), $validated['resolution'], $validated['reason'], $split);
        } catch (DomainException $e) {
            return back()->withErrors(['resolution' => $e->getMessage()]);
        }

        return back()->with('status', 'Dispute #'.$dispute->id.' resolved: '.$validated['resolution'].'.');
    }

    private function assertSameTransaction(EscrowTransaction $transaction, TransactionDispute $dispute): void
    {
        abort_unless((int) $dispute->escrow_transaction_id === (int) $transaction->id, 404);
    }
}
