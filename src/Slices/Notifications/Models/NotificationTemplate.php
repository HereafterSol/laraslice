<?php

namespace LaraSlice\Slices\Notifications\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A stored template (templates as DATA, NT-R3). Rows here
 * override the config-defined templates of the same key, so an
 * admin with notifications.edit can change wording without a
 * deploy; rendering always reads through
 * NotificationTemplateStore.
 */
class NotificationTemplate extends Model
{
    protected $table = 'notification_templates';

    protected $fillable = [
        'key', 'subject', 'body', 'revision', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'revision' => 'integer',
    ];
}
