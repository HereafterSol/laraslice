<?php

namespace LaraSlice\Wizard\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use LaraSlice\Wizard\StudioPermissions;
use Symfony\Component\HttpFoundation\Response;

class AuthorizeStudio
{
    /**
     * Require the given studio permission for this route. The
     * `studio.*` wildcard also satisfies the gate UNLESS enforced
     * mode is on (StudioPermissions — Phase 0).
     */
    public function handle(Request $request, Closure $next, string $permission = 'studio.access'): Response
    {
        $user = $request->user();

        if (! $user) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
            }

            return redirect()->guest(Route::has('login') ? route('login') : '/');
        }

        if (StudioPermissions::allows($user, $permission)) {
            return $next($request);
        }

        $message = "Access Denied: You do not have the required permission [{$permission}] for Slice Studio.";

        if ($request->expectsJson()) {
            return response()->json(['success' => false, 'message' => $message], 403);
        }

        abort(403, $message);
    }
}
