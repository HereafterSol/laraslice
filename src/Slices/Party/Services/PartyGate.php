<?php

namespace LaraSlice\Slices\Party\Services;

use Illuminate\Support\Facades\Schema;
use LaraSlice\Support\SettingsStore;

/**
 * The Party domain gate (spec §6). The slice SHIPS inert: tables
 * and models exist, but no behaviour attaches to Users until the
 * domain is enabled — by the activation step (which persists
 * `party.enabled` in settings), by config, or by env. The settings
 * row wins so activation never requires re-publishing config on a
 * host with a stale published copy (the G1 lesson).
 */
class PartyGate
{
    public const SETTING_KEY = 'party.enabled';

    public static function enabled(): bool
    {
        try {
            if (Schema::hasTable('settings')) {
                $stored = SettingsStore::get(self::SETTING_KEY);
                if ($stored !== null) {
                    return filter_var($stored, FILTER_VALIDATE_BOOLEAN);
                }
            }
        } catch (\Throwable) {
            // Settings unavailable (pre-migration): fall through.
        }

        $configured = config('laraslice.party.enabled');
        if ($configured !== null) {
            return (bool) $configured;
        }

        return filter_var(env('LARASLICE_PARTY_ENABLED', false), FILTER_VALIDATE_BOOLEAN);
    }

    public static function setEnabled(bool $enabled): void
    {
        SettingsStore::set(self::SETTING_KEY, $enabled ? '1' : '0', 'party', false, 'Party domain enabled (activation state)');
    }
}
