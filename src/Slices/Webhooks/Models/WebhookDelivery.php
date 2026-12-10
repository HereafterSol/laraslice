<?php

namespace LaraSlice\Slices\Webhooks\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One delivery of one event to one endpoint (WH declaration
 * 0.1.0). (endpoint_id, idempotency_key) is unique (WH-I4).
 */
class WebhookDelivery extends Model
{
    protected $table = 'webhook_deliveries';

    protected $fillable = [
        'endpoint_id', 'event', 'payload', 'idempotency_key', 'attempts',
        'next_attempt_at', 'status', 'response_code', 'response_excerpt',
        'signature', 'signature_timestamp', 'revision', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'attempts' => 'integer',
        'revision' => 'integer',
        'response_code' => 'integer',
        'signature_timestamp' => 'integer',
        'next_attempt_at' => 'datetime',
    ];

    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(WebhookEndpoint::class, 'endpoint_id');
    }
}
