<?php

namespace LaraSlice\Wizard\Middleware;

use Closure;
use Illuminate\Http\Request;
use LaraSlice\Wizard\StudioPermissions;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses studio actions that write code, run migrations or change data while the
 * application runs in production, unless explicitly allowed with
 * LARASLICE_WIZARD_ALLOW_IN_PRODUCTION=true. Also refuses every
 * write while the project freeze is on (Phase 0 kill-switch).
 */
class GuardStudioWrites
{
    public function handle(Request $request, Closure $next): Response
    {
        if (StudioPermissions::frozen()) {
            $message = 'Slice Studio is frozen for this project (incident freeze). '
                .'Writes are refused on every surface until the freeze is lifted.';

            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 403);
            }

            abort(403, $message);
        }

        if (app()->environment('production') && ! config('laraslice.wizard.allow_in_production', false)) {
            $message = 'Slice Studio cannot change code, migrations or data in production. '
                .'Make the change in development and deploy it, or set LARASLICE_WIZARD_ALLOW_IN_PRODUCTION=true.';

            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 403);
            }

            abort(403, $message);
        }

        return $next($request);
    }
}
