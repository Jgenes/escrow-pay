<?php

declare(strict_types=1);

namespace App\Http\Controllers\Escrow;

use App\Http\Controllers\Controller;
use App\Models\Escrow\ContractShare;
use App\Models\Escrow\EscrowTransaction;
use App\Models\User;
use App\Services\Escrow\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Manages the read-only public share link for a contract.
 *
 * Business rules:
 * - Only parties to the transaction (or platform staff) may create or
 *   revoke share links.
 * - At most one active link per transaction; sharing again reuses it so
 *   previously circulated links stay valid.
 * - Revoking invalidates the link immediately and permanently; the next
 *   share creates a brand-new token.
 * - Every create and revoke is audited.
 */
class ContractShareController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    public function store(Request $request, EscrowTransaction $transaction): JsonResponse|RedirectResponse
    {
        $this->authorizeManage($request->user(), $transaction);

        $share = ContractShare::query()
            ->where('transaction_id', $transaction->id)
            ->active()
            ->latest('id')
            ->first();

        if ($share === null) {
            $share = ContractShare::query()->create([
                'transaction_id' => $transaction->id,
                'token' => Str::random(64),
                'created_by' => (int) $request->user()->id,
            ]);

            $this->audit->log('escrow.contract_share.created', $share, null, [
                'transaction_id' => $transaction->id,
                'token_suffix' => substr($share->token, -8),
            ]);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Share link ready.',
                'data' => [
                    'share_url' => $share->shareUrl(),
                    'created_at' => $share->created_at?->toIso8601String(),
                ],
            ]);
        }

        return redirect()
            ->route('escrow.show', $transaction)
            ->with('share_url', $share->shareUrl());
    }

    public function revoke(Request $request, EscrowTransaction $transaction): JsonResponse|RedirectResponse
    {
        $this->authorizeManage($request->user(), $transaction);

        $revoked = 0;
        foreach (ContractShare::query()->where('transaction_id', $transaction->id)->active()->get() as $share) {
            $share->forceFill(['revoked_at' => now()])->save();
            $this->audit->log('escrow.contract_share.revoked', $share, null, [
                'transaction_id' => $transaction->id,
                'token_suffix' => substr($share->token, -8),
            ]);
            $revoked++;
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $revoked > 0 ? 'Share link revoked.' : 'No active share link to revoke.',
                'data' => ['revoked' => $revoked],
            ]);
        }

        return redirect()
            ->route('escrow.show', $transaction)
            ->with('status', $revoked > 0 ? 'Share link revoked.' : 'No active share link to revoke.');
    }

    private function authorizeManage(User $user, EscrowTransaction $transaction): void
    {
        if ($user->isStaff()) {
            return;
        }

        $isParty = $transaction->parties()->where('user_id', $user->id)->exists()
            || (int) $transaction->created_by === (int) $user->id;

        abort_unless($isParty, 403, 'You are not a party to this transaction.');
    }
}
