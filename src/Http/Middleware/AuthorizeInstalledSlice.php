<?php

declare(strict_types=1);

namespace LaraSlice\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use LaraSlice\Support\InstalledSliceNav;
use Symfony\Component\HttpFoundation\Response;

/**
 * Server-side RBAC enforcement for installed marketplace slice surfaces.
 *
 * - view: denies unauthenticated and `staff` role (403); allows Inspector (read-only) and admins.
 * - uninstall: allows ONLY Super Admin / School Admin outside Inspector Mode (403 otherwise).
 */
final class AuthorizeInstalledSlice
{
    public function handle(Request $request, Closure $next, string $ability = 'view'): Response
    {
        if (! (bool) config('laraslice.lifecycle.enabled', true)) {
            abort(404);
        }

        $user = $request->user();
        if ($user === null) {
            abort(403, 'Authentication required.');
        }

        if ($ability === 'uninstall') {
            abort_unless(
                InstalledSliceNav::canUninstall($user),
                403,
                'Only Super Admin or School Admin (outside Inspector Mode) may uninstall slices.'
            );

            return $next($request);
        }

        abort_unless(
            InstalledSliceNav::canView($user),
            403,
            'Installed slices are not accessible for this role.'
        );

        return $next($request);
    }
}
