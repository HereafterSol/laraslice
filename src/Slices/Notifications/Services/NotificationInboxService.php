<?php

namespace LaraSlice\Slices\Notifications\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use LaraSlice\Slices\Notifications\Exceptions\NotificationException;
use LaraSlice\Slices\Notifications\Models\Notification;

/**
 * Inbox read state (NT-R5). Every operation is scoped to the
 * owner: another principal's row is forbidden and unchanged.
 * markRead is idempotent (NT-I4).
 */
class NotificationInboxService
{
    /** @return Notification[] the user's in-app rows, newest first */
    public function inbox(int $userId, int $limit = 100): array
    {
        return Notification::query()
            ->where('user_id', $userId)->where('channel', 'inapp')
            ->orderByDesc('id')->limit($limit)->get()->all();
    }

    public function unreadCount(int $userId): int
    {
        return Notification::query()
            ->where('user_id', $userId)->where('channel', 'inapp')
            ->whereNull('read_at')->count();
    }

    public function markRead(Notification $notification, Authenticatable $actor): Notification
    {
        if ((int) $notification->user_id !== (int) $actor->id && ! NotificationPreferenceService::isPrivileged($actor)) {
            throw NotificationException::forbidden('notifications.forbidden', 'That actor may not read another principal\'s notifications.');
        }
        if ($notification->read_at === null) {
            $notification->forceFill([
                'read_at' => now(),
                'revision' => $notification->revision + 1,
                'updated_by' => NotificationPreferenceService::actorStamp($actor),
            ])->save();
        }

        return $notification;
    }

    /** @return int how many rows this call marked */
    public function markAllRead(Authenticatable $actor): int
    {
        $rows = Notification::query()
            ->where('user_id', $actor->id)->where('channel', 'inapp')
            ->whereNull('read_at')->get();
        foreach ($rows as $row) {
            $row->forceFill([
                'read_at' => now(),
                'revision' => $row->revision + 1,
                'updated_by' => NotificationPreferenceService::actorStamp($actor),
            ])->save();
        }

        return $rows->count();
    }

    public static function present(Notification $n): array
    {
        return [
            'id' => $n->id,
            'user_id' => (int) $n->user_id,
            'type' => $n->type,
            'channel' => $n->channel,
            'subject' => $n->subject,
            'body' => $n->body,
            'data' => $n->data,
            'status' => $n->status,
            'read_at' => $n->read_at?->toIso8601String(),
            'digest_batch_id' => $n->digest_batch_id,
            'revision' => (int) $n->revision,
            'created_by' => $n->created_by,
        ];
    }
}
