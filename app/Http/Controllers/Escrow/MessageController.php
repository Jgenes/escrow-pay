<?php

declare(strict_types=1);

namespace App\Http\Controllers\Escrow;

use App\Http\Controllers\Controller;
use App\Models\Escrow\EscrowTransaction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MessageController extends Controller
{
    public function store(Request $request, EscrowTransaction $transaction): RedirectResponse
    {
        $user = $request->user();

        $isParty = $transaction->parties()->where('user_id', $user->id)->exists()
            || (int) $transaction->created_by === (int) $user->id
            || $user->isStaff();

        abort_unless($isParty, 403);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'parent_id' => ['nullable', 'integer', 'exists:transaction_messages,id'],
        ]);

        $transaction->messages()->create([
            'user_id' => $user->id,
            'parent_id' => $validated['parent_id'] ?? null,
            'body' => $validated['body'],
        ]);

        return back()->with('status', 'Message sent.');
    }
}
