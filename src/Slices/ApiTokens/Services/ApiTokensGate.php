<?php

namespace LaraSlice\Slices\ApiTokens\Services;

use LaraSlice\Support\SettingsStore;

/**
 * The API Tokens slice gate (mirrors PartyGate). The slice's own
 * HTTP surface — the token management API endpoints and the admin
 * web UI — ships inert: routes are registered only while the gate
 * is on. Token storage and authentication are NOT gated: Sanctum
 * tokens issued through Auth login keep working either way, and
 * the revocation exclusion in ApiPersonalAccessToken::findToken()
 * is always active, because revocation is a state on the shared
 * store, not a feature of the management surface.
 *
 * Keys (documented here because config/laraslice.php is not
 * edited by this slice; both are read with code defaults):
 *   config: laraslice.apitokens.enabled   (default: null → env)
 *   env:    LARASLICE_API_TOKENS_ENABLED  (default: false)
 */
class ApiTokensGate
{
    public static function enabled(): bool
    {
        // Settings toggle wins (Admin Mode wiring): a super
        // admin can enable the surface from the Settings hub
        // without an env edit or redeploy. Routes register on
        // the next request.
        $stored = SettingsStore::get('apitokens.enabled');
        if ($stored !== null) {
            return filter_var($stored, FILTER_VALIDATE_BOOLEAN);
        }

        $configured = config('laraslice.apitokens.enabled');
        if ($configured !== null) {
            return filter_var($configured, FILTER_VALIDATE_BOOLEAN);
        }

        return filter_var(env('LARASLICE_API_TOKENS_ENABLED', false), FILTER_VALIDATE_BOOLEAN);
    }
}
