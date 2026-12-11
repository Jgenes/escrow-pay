<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Config-driven RBAC gate. Ability -> roles mapping lives in
 * config('escrow.abilities'); nothing is hardcoded here.
 */
class EnsurePlatformAbility
{
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->hasEscrowAbility($ability)) {
            abort(403, 'You are not authorized to perform this action.');
        }

        return $next($request);
    }
}
