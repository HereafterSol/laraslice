<?php

namespace LaraSlice\Slices\Notifications\Services;

use LaraSlice\Slices\Notifications\Exceptions\NotificationException;

/**
 * The notification TYPE REGISTRY (NT-R2): types are declared
 * DATA, read from config `laraslice.notifications.types`:
 *
 *   'welcome' => ['channels' => ['inapp','mail'],
 *                 'template' => 'welcome',
 *                 'defaults' => ['mail' => ['delivery' => 'digest']]]
 *
 * (defaults optional.) No service hard-codes a type name; a type
 * outside this registry is rejected with
 * notifications.unknown_type.
 */
class NotificationTypeRegistry
{
    public const CHANNELS = ['inapp', 'mail'];

    /** @return array<string, array> */
    public static function all(): array
    {
        return (array) config('laraslice.notifications.types', []);
    }

    public static function knows(string $type): bool
    {
        return array_key_exists($type, self::all());
    }

    /** @return array{channels: string[], template: string, defaults: array} */
    public static function get(string $type): array
    {
        $row = self::all()[$type] ?? null;
        if ($row === null) {
            throw NotificationException::validation(
                'notifications.unknown_type', 'That notification type is not in the registry.');
        }

        return [
            'channels' => array_values((array) ($row['channels'] ?? [])),
            'template' => (string) ($row['template'] ?? ''),
            'defaults' => (array) ($row['defaults'] ?? []),
        ];
    }

    /** Registry default delivery mode for (type, channel). */
    public static function defaultDelivery(string $type, string $channel): string
    {
        $defaults = self::get($type)['defaults'][$channel] ?? [];

        return (string) ($defaults['delivery'] ?? 'immediate');
    }

    /** Registry default enabled flag for (type, channel). */
    public static function defaultEnabled(string $type, string $channel): bool
    {
        $defaults = self::get($type)['defaults'][$channel] ?? [];
        if (array_key_exists('enabled', $defaults)) {
            return filter_var($defaults['enabled'], FILTER_VALIDATE_BOOLEAN);
        }

        return true;
    }
}
