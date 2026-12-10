<?php

namespace LaraSlice\Support;

use LaraSlice\Slices\Settings\Models\Setting;

/**
 * The sanctioned cross-slice path for the Settings store.
 * Slices must not import another slice's Models (SliceBoundary
 * rule); operational-settings resolvers (MediaSettings,
 * WebhookSettings, UserRetentionSettings, …) read through here
 * instead, and slice-owned operational state (Party gate,
 * backfill cursor) writes through here. Core code already
 * consumes the store directly — this facade gives slices the
 * same access without a boundary violation. Reads fail soft:
 * store missing/not installed → the caller's default. Writes
 * do not fail soft: a gate/cursor write that cannot persist
 * must surface, exactly as Setting::set() behaved before.
 */
class SettingsStore
{
    public static function get(string $key, mixed $default = null): mixed
    {
        try {
            $value = Setting::get($key, null);
        } catch (\Throwable) {
            return $default;
        }

        return $value === null || $value === '' ? $default : $value;
    }

    public static function set(string $key, mixed $value, string $group = 'general', bool $isSecret = false, ?string $description = null): void
    {
        Setting::set($key, $value, $group, $isSecret, $description);
    }
}
