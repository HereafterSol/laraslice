<?php

namespace LaraSlice\Slices\Notifications\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LaraSlice\Slices\Users\Models\User;

/**
 * One notification row = one (dispatch, channel) pair (NT
 * declaration 0.1.0). In-app rows are the inbox: read_at is the
 * read state. Mail rows are 'sent' (immediate) or
 * 'digest_pending' until a digest flush marks them 'sent' with
 * digest_batch_id set. A preference-disabled channel has NO row
 * at all (NT-I2).
 */
class Notification extends Model
{
    protected $table = 'notifications';

    protected $fillable = [
        'user_id', 'type', 'channel', 'subject', 'body', 'data',
        'status', 'read_at', 'digest_batch_id', 'revision',
        'created_by', 'updated_by',
    ];

    protected $casts = [
        'data' => 'array',
        'revision' => 'integer',
        'read_at' => 'datetime',
    ];

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function digestBatch(): BelongsTo
    {
        return $this->belongsTo(NotificationDigestBatch::class, 'digest_batch_id');
    }

    public function isUnread(): bool
    {
        return $this->channel === 'inapp' && $this->read_at === null;
    }
}
