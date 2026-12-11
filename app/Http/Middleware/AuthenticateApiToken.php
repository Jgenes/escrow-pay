<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Escrow\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bearer token authentication for the escrow API. Tokens are stored
 * hashed (SHA-256); raw tokens are shown once at creation and never
 * persisted.
 */
class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $header = (string) $request->bearerToken();

        if ($header === '') {
            return response()->json([
                'success' => false,
                'message' => 'Missing bearer token.',
            ], 401);
        }

        $token = ApiToken::query()
            ->where('token_hash', hash('sha256', $header))
            ->with('user')
            ->first();

        if ($token === null) {
            return response()->json(['success' => false, 'message' => 'Invalid API token.'], 401);
        }

        if ($token->expires_at !== null && $token->expires_at->isPast()) {
            return response()->json(['success' => false, 'message' => 'API token expired.'], 401);
        }

        $token->forceFill(['last_used_at' => now()])->save();
        $request->setUserResolver(fn () => $token->user);
        $request->attributes->set('api_token', $token);

        return $next($request);
    }
}
