<?php

namespace LaraSlice\Slices\Webhooks\Services;

use LaraSlice\Support\SettingsStore;

/**
 * Operational webhook options (UI rebuild S3 remainder, on the
 * Media settings pattern). Resolution order: Settings-store
 * override (super-admin, Settings workspace → Webhooks
 * section) → declared config (`laraslice.webhooks.backoff`).
 * Overrides are validated against declared ceilings and the
 * schedule is always returned ascending — an admin can tune
 * the retry policy, never break its shape.
 */
class WebhookSettings
{
    /** Ceilings for a single backoff step, in seconds. */
    public const MIN_STEP = 5;

    public const MAX_STEP = 86400;

    public static function value(string $key, mixed $default): mixed
    {
        return SettingsStore::get('webhooks.'.$key, $default);
    }

    /**
     * The effective retry schedule (seconds), ascending.
     *
     * @return list<int>
     */
    public static function backoff(): array
    {
        $declared = array_values((array) config('laraslice.webhooks.backoff', WebhookService::BACKOFF_SECONDS));
        $steps = [];
        foreach (['first', 'second', 'third'] as $i => $name) {
            $fallback = (int) ($declared[$i] ?? ($declared[count($declared) - 1] ?? 1500));
            $value = (int) self::value('backoff_'.$name.'_seconds', $fallback);
            $steps[] = max(self::MIN_STEP, min(self::MAX_STEP, $value));
        }
        sort($steps);

        return $steps;
    }
}
