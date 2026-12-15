<?php

namespace LaraSlice\Slices\Webhooks\Services;

use LaraSlice\Support\SettingsStore;

/**
 * The Webhooks slice gate (mirrors ApiTokensGate). The slice's
 * HTTP surface ships inert: routes are registered only while the
 * gate is on. The dispatcher service is NOT gated — other slices
 * may dispatch, and with no endpoints registered dispatch is a
 * no-op — but delivery only ever targets registered endpoints.
 *
 * Keys:
 *   config: laraslice.webhooks.enabled   (default: null → env)
 *   env:    LARASLICE_WEBHOOKS_ENABLED   (default: false)
 */
class WebhooksGate
{
    public static function enabled(): bool
    {
        // Settings toggle wins (Admin Mode wiring): a super
        // admin can enable the surface from the Settings hub
        // without an env edit or redeploy. Routes register on
        // the next request.
        $stored = SettingsStore::get('webhooks.enabled');
        if ($stored !== null) {
            return filter_var($stored, FILTER_VALIDATE_BOOLEAN);
        }

        $configured = config('laraslice.webhooks.enabled');
        if ($configured !== null) {
            return filter_var($configured, FILTER_VALIDATE_BOOLEAN);
        }

        return filter_var(env('LARASLICE_WEBHOOKS_ENABLED', false), FILTER_VALIDATE_BOOLEAN);
    }
}
