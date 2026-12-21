<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! $user->is_active) {
            return response()->json(['message' => 'Unauthorized access.'], 403);
        }

        if ($roles !== [] && ! $user->hasRole(...$roles)) {
            return response()->json([
                'message' => 'You do not have permission to access this module.',
            ], 403);
        }

        return $next($request);
    }
}
