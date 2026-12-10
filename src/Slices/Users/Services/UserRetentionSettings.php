<?php

namespace LaraSlice\Slices\Users\Services;

use LaraSlice\Support\SettingsStore;

/**
 * Purge-retention day count (census G6 fix). The legal knob
 * used to exist ONLY as an unpublished config key that took a
 * PHP Closure/array — a lawyer-facing setting that required
 * writing code. Now: the key is published in config (default
 * null = fail closed), and the Settings workspace (Users
 * section) can set the day count operationally.
 *
 * Resolution order: Settings-store override (clamped to the
 * declared ceiling) → config array declaration → null
 * (undeclared). A config Closure is NOT handled here — it is
 * the application's policy hook and outranks this value in
 * UserLifecycleService.
 */
class UserRetentionSettings
{
    /** Ceiling for the admin-set day count (10 years). */
    public const MAX_DAYS = 3650;

    public static function minAnonymisedDays(): ?int
    {
        $value = SettingsStore::get('users.purge_min_anonymised_days', null);
        if ($value !== null && $value !== '') {
            return max(0, min(self::MAX_DAYS, (int) $value));
        }

        $declared = config('laraslice.users.purge_retention');
        if (is_array($declared) && array_key_exists('min_anonymised_days', $declared)) {
            return (int) $declared['min_anonymised_days'];
        }

        return null;
    }
}
