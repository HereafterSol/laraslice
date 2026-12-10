<?php

namespace LaraSlice\Slices\Webhooks\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A principal-owned webhook endpoint (WH declaration 0.1.0).
 * The signing secret is stored encrypted (secret_encrypted) with
 * a SHA-256 fingerprint (secret_hash); the plaintext is never
 * observable (WH-I1).
 */
class WebhookEndpoint extends Model
{
    use SoftDeletes;

    protected $table = 'webhook_endpoints';

    protected $fillable = [
        'user_id', 'url', 'secret_encrypted', 'secret_hash', 'events',
        'status', 'revision', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'events' => 'array',
        'revision' => 'integer',
    ];

    protected $hidden = ['secret_encrypted'];

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class, 'endpoint_id');
    }

    public function subscribesTo(string $event): bool
    {
        return $this->status === 'active' && in_array($event, (array) $this->events, true);
    }
}
