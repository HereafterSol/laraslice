<?php

namespace LaraSlice\Slices\Notifications\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A per-user, per-type, per-channel preference (NT-R4).
 * (user_id, type, channel) is unique. `enabled=false` means the
 * channel produces no row and no send attempt at dispatch.
 * `delivery` (mail only): immediate | digest; null = registry
 * default (immediate).
 */
class NotificationPreference extends Model
{
    protected $table = 'notification_preferences';

    protected $fillable = [
        'user_id', 'type', 'channel', 'enabled', 'delivery',
        'revision', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'revision' => 'integer',
    ];
}
