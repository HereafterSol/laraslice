<?php

namespace LaraSlice\Slices\Notifications\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One flushed digest: exactly one mail sent for `count`
 * collected digest_pending mail rows (NT-R6 / NT-I5).
 */
class NotificationDigestBatch extends Model
{
    protected $table = 'notification_digest_batches';

    protected $fillable = [
        'user_id', 'count', 'subject', 'body', 'status',
        'revision', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'count' => 'integer',
        'revision' => 'integer',
    ];

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'digest_batch_id');
    }
}
