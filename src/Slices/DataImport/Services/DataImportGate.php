<?php

namespace LaraSlice\Slices\DataImport\Services;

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
        $configured = config('laraslice.dataimport.enabled');
        if ($configured !== null) {
            return filter_var($configured, FILTER_VALIDATE_BOOLEAN);
        }

        return filter_var(env('LARASLICE_DATAIMPORT_ENABLED', false), FILTER_VALIDATE_BOOLEAN);
    }
}
