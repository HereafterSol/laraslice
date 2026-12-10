<?php

namespace LaraSlice\Slices\Notifications\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use LaraSlice\Core\Audit\AuditLogger;
use LaraSlice\Core\Security\Access;
use LaraSlice\Slices\Notifications\Exceptions\NotificationException;
use LaraSlice\Slices\Notifications\Models\NotificationPreference;

/**
 * Per-user channel preferences (NT-R4). Resolution for a
 * (user, type, channel): the stored preference row wins; absent
 * a row, the registry default applies. Mutations carry C1
 * actor stamps and an AuditLogger record at this true source.
 */
class NotificationPreferenceService
{
    public static function actorStamp(Authenticatable $actor): string
    {
        return 'principal:'.$actor->id;
    }

    public static function isPrivileged(?Authenticatable $actor): bool
    {
        if ($actor === null) {
            return false;
        }

        return Access::isSuperAdmin($actor)
            || Access::isSuperDev($actor)
            || Access::allows($actor, 'notifications.edit');
    }

    /** Effective preference: ['enabled' => bool, 'delivery' => string] */
    public function effective(int $userId, string $type, string $channel): array
    {
        $row = NotificationPreference::query()
            ->where('user_id', $userId)->where('type', $type)->where('channel', $channel)
            ->first();
        if ($row === null) {
            return [
                'enabled' => NotificationTypeRegistry::defaultEnabled($type, $channel),
                'delivery' => NotificationTypeRegistry::defaultDelivery($type, $channel),
            ];
        }

        return [
            'enabled' => (bool) $row->enabled,
            'delivery' => $row->delivery ?? NotificationTypeRegistry::defaultDelivery($type, $channel),
        ];
    }

    /** @return NotificationPreference[] every stored row for the user */
    public function forUser(int $userId): array
    {
        return NotificationPreference::query()->where('user_id', $userId)->orderBy('type')->orderBy('channel')->get()->all();
    }

    /**
     * Set (create or update) one preference. $changes may carry
     * 'enabled' (bool) and/or 'delivery' (immediate|digest).
     */
    public function set(Authenticatable $target, string $type, string $channel, array $changes, ?Authenticatable $actor = null): NotificationPreference
    {
        $actor ??= $target;
        if ((int) $actor->id !== (int) $target->id && ! self::isPrivileged($actor)) {
            throw NotificationException::forbidden('notifications.forbidden', 'That actor may not change another principal\'s preferences.');
        }
        if (! NotificationTypeRegistry::knows($type)) {
            throw NotificationException::validation('notifications.unknown_type', 'That notification type is not in the registry.');
        }
        if (! in_array($channel, NotificationTypeRegistry::CHANNELS, true)) {
            throw NotificationException::validation('notifications.invalid_input', 'That input is not valid for this operation.');
        }
        if (isset($changes['delivery']) && ! in_array($changes['delivery'], ['immediate', 'digest'], true)) {
            throw NotificationException::validation('notifications.invalid_input', 'That input is not valid for this operation.');
        }

        $row = NotificationPreference::query()
            ->where('user_id', $target->id)->where('type', $type)->where('channel', $channel)
            ->first();
        if ($row === null) {
            $row = NotificationPreference::create([
                'user_id' => $target->id, 'type' => $type, 'channel' => $channel,
                'enabled' => $changes['enabled'] ?? NotificationTypeRegistry::defaultEnabled($type, $channel),
                'delivery' => $changes['delivery'] ?? null,
                'revision' => 1,
                'created_by' => self::actorStamp($actor),
                'updated_by' => self::actorStamp($actor),
            ]);
        } else {
            $fill = ['revision' => $row->revision + 1, 'updated_by' => self::actorStamp($actor)];
            if (array_key_exists('enabled', $changes)) {
                $fill['enabled'] = (bool) $changes['enabled'];
            }
            if (array_key_exists('delivery', $changes)) {
                $fill['delivery'] = $changes['delivery'];
            }
            $row->forceFill($fill)->save();
        }

        AuditLogger::record([
            'slice' => 'notifications',
            'action' => 'notifications.preference_changed',
            'actor_id' => $actor->id,
            'entity_type' => 'notification_preference',
            'entity_id' => $row->id,
            'metadata' => ['user_id' => (int) $target->id, 'type' => $type, 'channel' => $channel, 'changes' => $changes],
        ]);

        return $row;
    }
}
