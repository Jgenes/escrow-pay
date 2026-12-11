<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Escrow\ApiToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ApiTokenController extends Controller
{
    public function index(Request $request): View
    {
        return view('settings.api-tokens', [
            'tokens' => $request->user()->apiTokens()->latest()->get(),
            'newToken' => $request->session()->get('new_api_token'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);

        $plain = 'alp_'.Str::random(48);

        $request->user()->apiTokens()->create([
            'name' => $validated['name'],
            'token_hash' => hash('sha256', $plain),
            'last_four' => substr($plain, -4),
            'abilities' => 'escrow:*',
            'expires_at' => isset($validated['expires_in_days']) ? now()->addDays((int) $validated['expires_in_days']) : null,
        ]);

        return redirect()
            ->route('api-tokens.index')
            ->with('new_api_token', $plain)
            ->with('status', 'API token created. Copy it now — it will not be shown again.');
    }

    public function destroy(Request $request, ApiToken $token): RedirectResponse
    {
        abort_unless((int) $token->user_id === (int) $request->user()->id, 403);

        $token->delete();

        return back()->with('status', 'API token revoked.');
    }
}
