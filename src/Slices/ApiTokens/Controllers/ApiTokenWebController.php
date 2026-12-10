<?php

namespace LaraSlice\Slices\ApiTokens\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use LaraSlice\Slices\ApiTokens\Exceptions\ApiTokenException;
use LaraSlice\Slices\ApiTokens\Services\ApiTokenService;

/**
 * API Tokens slice — minimal admin web UI (registered under
 * /admin/api-tokens while ApiTokensGate is on), following the
 * Settings/Users web controller + Blade conventions. A
 * non-privileged user manages exactly its own tokens here; a
 * privileged actor sees every principal's tokens (AT-R8).
 */
class ApiTokenWebController extends Controller
{
    public function __construct(protected ApiTokenService $service) {}

    public function index(Request $request): View
    {
        return view('api_tokens::index', [
            'tokens' => $this->service->listFor($request->user()),
            'isPrivileged' => ApiTokenService::isPrivileged($request->user()),
            'plainToken' => $request->session()->get('plain_token'),
            // Scope picker options: the configured ability set
            // (the wildcard is added in the view for privileged
            // actors only — the service enforces it regardless).
            'scopeOptions' => array_values((array) config('laraslice.auth.api_token_abilities', ['api.access'])),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'label' => 'required|string|max:100',
            'scopes' => 'nullable',
            'scopes.*' => 'string|max:100',
            'scopes_text' => 'nullable|string|max:500',
            'expiry_preset' => 'nullable|in:7d,30d,90d,never,custom',
            'expiry_minutes' => 'nullable|integer|min:0',
        ]);

        // Scopes arrive as checkbox picks and/or free text
        // (legacy string form still accepted).
        $scopes = null;
        $picked = [];
        if (! empty($validated['scopes'])) {
            $picked = is_array($validated['scopes'])
                ? array_values($validated['scopes'])
                : array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string) $validated['scopes']))));
        }
        if (! empty($validated['scopes_text'])) {
            $picked = array_merge($picked, array_filter(array_map('trim', preg_split('/[\s,]+/', $validated['scopes_text']))));
        }
        if ($picked !== []) {
            $scopes = array_values(array_unique($picked));
        }

        // Expiry presets (GitHub PAT pattern) instead of raw
        // minutes; "custom" keeps the minutes field.
        $expiryMinutes = isset($validated['expiry_minutes']) ? (int) $validated['expiry_minutes'] : null;
        if (! empty($validated['expiry_preset'])) {
            $expiryMinutes = match ($validated['expiry_preset']) {
                '7d' => 10080,
                '30d' => 43200,
                '90d' => 129600,
                'never' => 0,
                default => $expiryMinutes,
            };
        }

        try {
            $issued = $this->service->issue(
                $request->user(),
                $validated['label'],
                $scopes,
                $expiryMinutes,
                $request->user(),
            );
        } catch (ApiTokenException $e) {
            return back()->withErrors(['token' => $e->getMessage()])->withInput();
        }

        // Shown once (AT-R3): flashed to the very next page load
        // only; it is never stored anywhere server-side.
        return redirect()->route('apitokens.index')
            ->with('success', 'Token issued. Copy it now: it is shown only once.')
            ->with('plain_token', $issued['plainTextToken']);
    }

    public function revoke(Request $request, int $id): RedirectResponse
    {
        try {
            $this->service->revoke(
                $this->service->find($id),
                $request->user(),
                $request->input('reason') !== null ? (string) $request->input('reason') : null,
            );
        } catch (ApiTokenException $e) {
            return back()->withErrors(['token' => $e->getMessage()]);
        }

        return redirect()->route('apitokens.index')->with('success', 'Token revoked.');
    }
}
