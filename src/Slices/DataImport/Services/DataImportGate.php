<?php

namespace LaraSlice\Slices\DataImport\Services;

use LaraSlice\Support\SettingsStore;

/**
 * The Data Import slice gate (mirrors QueuesGate). The slice's
 * HTTP surface ships inert: routes are registered only while
 * the gate is on. Services themselves are NOT gated.
 *
 * Keys:
 *   config: laraslice.dataimport.enabled   (default: null → env)
 *   env:    LARASLICE_DATAIMPORT_ENABLED   (default: false)
 */
class DataImportGate
{
    public static function enabled(): bool
    {
        // Settings toggle wins (Admin Mode wiring): a super
        // admin can enable the surface from the Settings hub
        // without an env edit or redeploy. Routes register on
        // the next request.
        $stored = SettingsStore::get('dataimport.enabled');
        if ($stored !== null) {
            return filter_var($stored, FILTER_VALIDATE_BOOLEAN);
        }

        $configured = config('laraslice.dataimport.enabled');
        if ($configured !== null) {
            return filter_var($configured, FILTER_VALIDATE_BOOLEAN);
        }

        return filter_var(env('LARASLICE_DATAIMPORT_ENABLED', false), FILTER_VALIDATE_BOOLEAN);
    }
}
