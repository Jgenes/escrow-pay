<?php

declare(strict_types=1);

namespace App\Http\Controllers\Escrow;

use App\Http\Controllers\Controller;
use App\Models\Escrow\EscrowTransaction;
use App\Models\Escrow\TransactionMilestone;
use App\Services\Escrow\MilestoneService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MilestoneController extends Controller
{
    public function __construct(private readonly MilestoneService $milestones) {}

    public function submit(Request $request, EscrowTransaction $transaction, TransactionMilestone $milestone): RedirectResponse
    {
        $this->assertSameTransaction($transaction, $milestone);

        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:2000'],
            'evidence' => ['nullable', 'array', 'max:5'],
            'evidence.*' => ['file', 'max:'.(int) config('escrow.uploads.max_kilobytes')],
        ]);

        try {
            $this->milestones->submit($milestone, $request->user(), $request->file('evidence', []), $validated['note'] ?? null);
        } catch (DomainException $e) {
            return back()->withErrors(['note' => $e->getMessage()]);
        }

        return back()->with('status', 'Milestone "'.$milestone->name.'" submitted for review.');
    }

    public function approve(Request $request, EscrowTransaction $transaction, TransactionMilestone $milestone): RedirectResponse
    {
        $this->assertSameTransaction($transaction, $milestone);

        $validated = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);

        try {
            $this->milestones->approve($milestone, $request->user(), $validated['note'] ?? null);
        } catch (DomainException $e) {
            return back()->withErrors(['note' => $e->getMessage()]);
        }

        return back()->with('status', 'Milestone "'.$milestone->name.'" approved.');
    }

    public function requestRevision(Request $request, EscrowTransaction $transaction, TransactionMilestone $milestone): RedirectResponse
    {
        $this->assertSameTransaction($transaction, $milestone);

        $validated = $request->validate(['reason' => ['required', 'string', 'max:2000']]);

        try {
            $this->milestones->requestRevision($milestone, $request->user(), $validated['reason']);
        } catch (DomainException $e) {
            return back()->withErrors(['reason' => $e->getMessage()]);
        }

        return back()->with('status', 'Revision requested for "'.$milestone->name.'".');
    }

    private function assertSameTransaction(EscrowTransaction $transaction, TransactionMilestone $milestone): void
    {
        abort_unless((int) $milestone->escrow_transaction_id === (int) $transaction->id, 404);
    }
}
