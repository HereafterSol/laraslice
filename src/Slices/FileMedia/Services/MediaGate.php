<?php

namespace LaraSlice\Slices\FileMedia\Services;

use LaraSlice\Support\SettingsStore;

/**
 * The File/Media slice gate (mirrors NotificationsGate). The
 * slice's HTTP surface ships inert: routes are registered only
 * while the gate is on. The services are NOT gated — other
 * slices may store media programmatically under the same
 * posture.
 *
 * Keys:
 *   config: laraslice.media.enabled   (default: null → env)
 *   env:    LARASLICE_MEDIA_ENABLED   (default: false)
 */
class MediaGate
{
    public static function enabled(): bool
    {
        // Settings toggle wins (Admin Mode wiring): a super
        // admin can enable the surface from the Settings hub
        // without an env edit or redeploy. Routes register on
        // the next request.
        $stored = SettingsStore::get('media.enabled');
        if ($stored !== null) {
            return filter_var($stored, FILTER_VALIDATE_BOOLEAN);
        }

        $configured = config('laraslice.media.enabled');
        if ($configured !== null) {
            return filter_var($configured, FILTER_VALIDATE_BOOLEAN);
        }

        return filter_var(env('LARASLICE_MEDIA_ENABLED', false), FILTER_VALIDATE_BOOLEAN);
    }
}
