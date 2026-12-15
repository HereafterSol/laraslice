<?php

namespace LaraSlice\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforce Sanctum token scopes on API routes (P0 review 12 Dec 2026:
 * scopes were issued but never checked — a read-only token could write
 * with the full role of its owner).
 *
 * Hosts attach this to their api middleware group. Session-authenticated
 * requests (no bearer token) pass through — role guards still apply.
 * Bearer requests need:
 *   read  (GET/HEAD/OPTIONS): '*', 'api.access' or 'api.read'
 *   write (POST/PUT/PATCH/DELETE): '*', 'api.access' or 'api.write'
 * Any other scope set is denied, never silently widened.
 */
class EnforceApiTokenScope
{
    public function handle(Request $request, Closure $next): Response
    {
        // Group middleware may run before the route's auth:sanctum, so
        // resolve the sanctum guard explicitly when a bearer is present.
        $user = $request->bearerToken()
            ? ($request->user('sanctum') ?? $request->user())
            : $request->user();
        $token = ($user && method_exists($user, 'currentAccessToken'))
            ? $user->currentAccessToken()
            : null;

        // No bearer token (session auth / anonymous): nothing to scope.
        // TransientToken (session) has no abilities property check needed.
        if ($token === null || ! isset($token->abilities)) {
            return $next($request);
        }

        $abilities = array_values((array) $token->abilities);
        $mutating = in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true);
        $allowed = $mutating
            ? ['*', 'api.access', 'api.write']
            : ['*', 'api.access', 'api.read', 'api.write'];

        if (array_intersect($abilities, $allowed) === []) {
            abort(403, 'API token scope does not allow this operation.');
        }

        return $next($request);
    }
}
