<?php

declare(strict_types=1);

namespace LaraSlice\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use LaraSlice\Core\Lifecycle\SliceLifecycleRegistry;
use LaraSlice\Support\InstalledSliceNav;

final class InstalledSliceController
{
    public function __construct(private readonly SliceLifecycleRegistry $registry) {}

    public function show(Request $request, string $slice): View
    {
        if (! (bool) config('laraslice.lifecycle.enabled', true)) {
            abort(404);
        }

        $record = $this->registry->findActive($slice);
        if ($record === null) {
            abort(404, "Installed slice '{$slice}' is not active.");
        }

        $declaration = $this->registry->declaration((string) $record['name']);
        if ($declaration === null) {
            abort(404, "Declaration missing for '{$slice}'.");
        }

        $user = $request->user();

        return view('laraslice::installed-slice', [
            'record' => $record,
            'declaration' => $declaration,
            'canUninstall' => InstalledSliceNav::canUninstall($user),
            'isInspector' => InstalledSliceNav::isInspector($user),
            'layout' => (string) config('laraslice.lifecycle.layout', 'layouts.app'),
        ]);
    }

    public function uninstall(Request $request, string $slice): RedirectResponse|Response|JsonResponse
    {
        if (! (bool) config('laraslice.lifecycle.enabled', true)) {
            abort(404);
        }

        $record = $this->registry->find($slice);
        if ($record === null) {
            abort(404, "Installed slice '{$slice}' not found.");
        }

        $result = $this->registry->uninstall((string) $record['name']);
        $label = (string) (($this->registry->declaration((string) $record['name'])['label'] ?? null) ?: $record['name']);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'slice' => $record['name'],
                'state' => $result['state'],
                'ledger' => $result['ledger'],
            ]);
        }

        $home = (string) (config('laraslice.auth.home_url')
            ?: (Route::has('dashboard') ? route('dashboard') : '/'));

        return redirect($home)->with('status', "{$label} uninstalled ({$result['state']}).");
    }
}
