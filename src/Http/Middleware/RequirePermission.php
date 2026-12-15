<?php

declare(strict_types=1);

namespace LaraSlice\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use LaraSlice\Core\Security\Access;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route gate on a declared slice permission (e.g. `workflows.view`).
 * Access::allows resolves platform grant (super-admin/super-dev),
 * per-person overrides and role permissions — the same authority every
 * other core surface uses. Guests are left to the auth middleware.
 */
final class RequirePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();
        if ($user === null) {
            abort(403, 'Authentication required.');
        }
        abort_unless(
            Access::allows($user, $permission),
            403,
            "Access Denied: you do not have the {$permission} permission."
        );

        return $next($request);
    }
}
