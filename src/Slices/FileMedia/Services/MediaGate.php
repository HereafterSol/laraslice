<?php

namespace LaraSlice\Slices\FileMedia\Services;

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
        $configured = config('laraslice.media.enabled');
        if ($configured !== null) {
            return filter_var($configured, FILTER_VALIDATE_BOOLEAN);
        }

        return filter_var(env('LARASLICE_MEDIA_ENABLED', false), FILTER_VALIDATE_BOOLEAN);
    }
}
