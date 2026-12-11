<?php

declare(strict_types=1);

namespace App\Http\Controllers\Escrow;

use App\Http\Controllers\Controller;
use App\Models\Escrow\EscrowTransaction;
use App\Services\Escrow\ReleaseService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReleaseController extends Controller
{
    public function __construct(private readonly ReleaseService $releases) {}

    public function store(Request $request, EscrowTransaction $transaction): RedirectResponse
    {
        $isParty = $transaction->parties()->where('user_id', $request->user()->id)->exists() || $request->user()->isStaff();
        abort_unless($isParty, 403, 'Only transaction parties or platform staff may release funds.');

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'payee_user_id' => ['required', 'integer', 'exists:users,id'],
            'milestone_id' => ['nullable', 'integer', 'exists:transaction_milestones,id'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $release = $this->releases->release(
                $transaction,
                number_format((float) $validated['amount'], 2, '.', ''),
                (int) $validated['payee_user_id'],
                $request->user(),
                isset($validated['milestone_id']) ? (int) $validated['milestone_id'] : null,
                $validated['reason'] ?? null,
            );
        } catch (DomainException $e) {
            return back()->withErrors(['amount' => $e->getMessage()]);
        }

        return back()->with('status', sprintf('%s %s released. Reference %s.', $release->currency, $release->amount, $release->idempotency_key));
    }
}
