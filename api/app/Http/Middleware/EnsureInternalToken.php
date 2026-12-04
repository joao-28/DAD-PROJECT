<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protects endpoints that are only meant to be called by the internal
 * WebSocket service (Node.js). The service authenticates with a shared secret
 * sent in the X-Internal-Token header.
 */
class EnsureInternalToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = config('services.internal.token');

        if (! is_string($expected) || $expected === '') {
            abort(503, 'The internal API token is not configured.');
        }

        if (! hash_equals($expected, (string) $request->header('X-Internal-Token'))) {
            abort(401, 'Invalid internal token.');
        }

        return $next($request);
    }
}
