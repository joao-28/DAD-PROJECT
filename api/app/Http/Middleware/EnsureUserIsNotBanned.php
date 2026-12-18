<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects requests made with the token of a banned account. Accounts are
 * banned through the admin panel, which also revokes their tokens; this
 * middleware is a second line of defence.
 */
class EnsureUserIsNotBanned
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && method_exists($user, 'isBanned') && $user->isBanned()) {
            $token = $user->currentAccessToken();

            if ($token !== null && method_exists($token, 'delete')) {
                $token->delete();
            }

            return response()->json([
                'message' => 'This account has been banned.',
            ], 403);
        }

        return $next($request);
    }
}
