<?php

namespace LaraSlice\Slices\Notifications\Services;

use LaraSlice\Support\SettingsStore;

/**
 * The Notifications slice gate (mirrors WebhooksGate). The
 * slice's HTTP surface ships inert: routes are registered only
 * while the gate is on. The services are NOT gated — other
 * slices may dispatch notifications programmatically, and
 * dispatch to a user with no preferences uses registry defaults.
 *
 * Keys:
 *   config: laraslice.notifications.enabled   (default: null → env)
 *   env:    LARASLICE_NOTIFICATIONS_ENABLED   (default: false)
 */
class NotificationsGate
{
    public static function enabled(): bool
    {
        // Settings toggle wins (Admin Mode wiring): a super
        // admin can enable the surface from the Settings hub
        // without an env edit or redeploy. Routes register on
        // the next request.
        $stored = SettingsStore::get('notifications.enabled');
        if ($stored !== null) {
            return filter_var($stored, FILTER_VALIDATE_BOOLEAN);
        }

        $configured = config('laraslice.notifications.enabled');
        if ($configured !== null) {
            return filter_var($configured, FILTER_VALIDATE_BOOLEAN);
        }

        return filter_var(env('LARASLICE_NOTIFICATIONS_ENABLED', false), FILTER_VALIDATE_BOOLEAN);
    }
}
