<?php

namespace LaraSlice\Slices\ApiTokens\Models;

use Laravel\Sanctum\PersonalAccessToken;

/**
 * Sanctum personal access token, extended with the API Tokens
 * slice's revocation state (declaration 0.1.0, AT-R1/AT-R5).
 *
 * Registered via Sanctum::usePersonalAccessTokenModel() in the
 * package provider. The load-bearing override is findToken():
 * a token whose revoked_at is set MUST NOT authenticate, so the
 * lookup itself excludes revoked rows — Sanctum's Guard resolves
 * every bearer <redacted> through findToken(), which makes the
 * exclusion effective for every Sanctum-protected route, with no
 * per-route code. Expiry needs no override: Sanctum's Guard
 * already rejects expires_at in the past, and already stamps
 * last_used_at on a successful authentication (AT-R7's touch).
 *
 * Column mapping to the declared api_token model (AT-R1):
 * Sanctum's storage shape predates the declaration and is kept
 * unchanged — `name` is the declared `label`, `token` is the
 * declared `token_hash` (SHA-256 of the bearer value, the value
 * itself never stored, AT-R3), and the `tokenable` morph is the
 * declared `user_id` principal. revoked_at / revoked_reason are
 * the declared fields, added by this slice's migration.
 */
class ApiPersonalAccessToken extends PersonalAccessToken
{
    /**
     * Pinned explicitly: Eloquent would otherwise derive
     * `api_personal_access_tokens` from this subclass's name —
     * the store is Sanctum's existing table, unchanged.
     */
    protected $table = 'personal_access_tokens';

    protected $casts = [
        'abilities' => 'json',
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    protected $fillable = [
        'name',
        'token',
        'abilities',
        'expires_at',
        'revoked_at',
        'revoked_reason',
    ];

    /**
     * Find the token instance matching the given token, excluding
     * revoked tokens (AT-R5/AT-R6: revocation is effective at the
     * stamped instant). Mirrors Sanctum's own lookup, plus the
     * revoked_at constraint on both the bare-hash and id|value
     * forms.
     */
    public static function findToken($token)
    {
        if (strpos($token, '|') === false) {
            return static::where('token', hash('sha256', $token))
                ->whereNull('revoked_at')
                ->first();
        }

        [$id, $token] = explode('|', $token, 2);

        if ($instance = static::whereNull('revoked_at')->find($id)) {
            return hash_equals($instance->token, hash('sha256', $token)) ? $instance : null;
        }

        return null;
    }

    /** Computed state (spec §2): revoked > expired > active. */
    public function state(): string
    {
        if ($this->revoked_at !== null) {
            return 'revoked';
        }

        if ($this->expires_at !== null && $this->expires_at->isPast()) {
            return 'expired';
        }

        return 'active';
    }
}
