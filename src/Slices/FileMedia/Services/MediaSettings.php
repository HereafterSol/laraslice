<?php

namespace LaraSlice\Slices\FileMedia\Services;

use LaraSlice\Support\SettingsStore;

/**
 * Operational media options (UI rebuild S3). Resolution order:
 * Settings-store override (super-admin, Settings workspace →
 * Media section) → config/env default. This is the settings
 * architecture the platform promises: small operational changes
 * never require an env edit, while the declaration/config remains
 * the ceiling (e.g. allowed types can only be NARROWED from the
 * admin UI, never widened past the declared mime_map).
 */
class MediaSettings
{
    public static function value(string $key, mixed $default): mixed
    {
        // Sanctioned cross-slice read path (SliceBoundary rule);
        // fails soft to the default when the store is absent.
        return SettingsStore::get('media.'.$key, $default);
    }

    public static function int(string $key, int $default): int
    {
        return (int) self::value($key, $default);
    }

    public static function bool(string $key, bool $default): bool
    {
        $value = self::value($key, $default);

        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }
}
