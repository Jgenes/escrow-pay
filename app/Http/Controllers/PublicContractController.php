<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Escrow\ContractShare;
use App\Services\Escrow\AuditLogger;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Guest-accessible, read-only contract summary behind an unguessable,
 * revocable share token.
 *
 * Privacy rules:
 * - Contract terms only: reference, title, status, amount, terms,
 *   milestones and party names/roles.
 * - Contact details are masked (j***@example.com); wallet balances,
 *   fees, ledgers and identity data are never exposed.
 * - No action of any kind is possible from this page.
 * - Every view is counted and audited.
 */
class PublicContractController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    public function show(string $token): View|Response
    {
        $share = ContractShare::query()
            ->where('token', $token)
            ->with(['transaction.parties.user', 'transaction.milestones', 'transaction.creator'])
            ->first();

        if ($share === null || ! $share->isActive()) {
            return response()->view('contract.unavailable', [
                'reason' => $share?->revoked_at !== null ? 'revoked' : 'unavailable',
            ], 404);
        }

        $transaction = $share->transaction;

        $share->forceFill([
            'view_count' => $share->view_count + 1,
            'last_viewed_at' => now(),
        ])->save();

        $this->audit->log('escrow.contract_share.viewed', $share, null, [
            'transaction_id' => $transaction->id,
            'token_suffix' => substr($share->token, -8),
        ]);

        return view('contract.shared', [
            'transaction' => $transaction,
            'share' => $share,
            'parties' => $transaction->parties->map(fn ($party) => [
                'name' => $party->user->name ?? 'Pending invitee',
                'role' => $party->role->value,
                'status' => $party->status->value,
                'email' => $this->maskEmail($party->user->email ?? $party->invitation_email),
            ]),
        ]);
    }

    private function maskEmail(?string $email): ?string
    {
        if ($email === null || $email === '') {
            return null;
        }

        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return substr($local, 0, 1).'***@'.$domain;
    }
}
