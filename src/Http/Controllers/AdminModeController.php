<?php

namespace LaraSlice\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use LaraSlice\Core\Audit\AuditLogger;
use LaraSlice\Support\AdminMode;

/**
 * The one mode switch (Admin Mode contract): POST sets the
 * session mode for users who may use it; entering Admin mode
 * writes an audit entry. Logout resets via session
 * invalidation.
 */
class AdminModeController
{
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless(AdminMode::canUse($user), 403);

        $mode = $request->input('mode') === AdminMode::ADMIN
            ? AdminMode::ADMIN
            : AdminMode::BUSINESS;

        $request->session()->put(AdminMode::SESSION_KEY, $mode);

        if ($mode === AdminMode::ADMIN) {
            try {
                AuditLogger::record([
                    'slice' => 'admin',
                    'action' => 'admin.mode_entered',
                    'actor_id' => $user->id ?? null,
                    'metadata' => ['mode' => 'admin'],
                ]);
            } catch (\Throwable) {
                // Auditing annotates entry; it must never block it.
            }
        }

        return redirect()->back(fallback: url('/'));
    }
}
