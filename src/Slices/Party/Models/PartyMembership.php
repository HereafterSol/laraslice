<?php

namespace LaraSlice\Slices\Party\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A membership is a first-class, typed, REVOCABLE edge between two
 * parties (spec §4). The relationship vocabulary is bounded — the
 * core slugs in CORE_RELATIONSHIPS, or a namespaced extension
 * (`<namespace>:<slug>` / `<namespace>.<slug>`). role_in_context is
 * descriptive text for humans; it is NEVER an authorisation input
 * (chair ruling D3). Revocation is a state, never a delete.
 */
class PartyMembership extends Model
{
    use SoftDeletes;

    protected $table = 'party_memberships';

    public const CORE_RELATIONSHIPS = ['member-of', 'employee-of', 'child-of', 'guardian-of'];

    /** Relationships that can grant act-on-behalf delegation (§5). */
    public const DELEGATING_RELATIONSHIPS = ['guardian-of', 'member-of'];

    protected $fillable = [
        'container_party_id',
        'member_party_id',
        'relationship',
        'role_in_context',
        'valid_from',
        'valid_to',
        'status',
        'granted_by',
        'granted_at',
        'revoked_by',
        'revoked_at',
        'revision',
    ];

    protected $casts = [
        'valid_from' => 'datetime',
        'valid_to' => 'datetime',
        'granted_at' => 'datetime',
        'revoked_at' => 'datetime',
        'revision' => 'integer',
    ];

    public function containerParty(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'container_party_id');
    }

    public function memberParty(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'member_party_id');
    }

    /** Is this edge live at the given instant (active + in-window)? */
    public function isLive(?\DateTimeInterface $at = null): bool
    {
        if ($this->status !== 'active') {
            return false;
        }
        $at ??= now();
        if ($this->valid_from !== null && $this->valid_from > $at) {
            return false;
        }
        if ($this->valid_to !== null && $this->valid_to <= $at) {
            return false;
        }

        return true;
    }

    /** Bounded-vocabulary check: core slug or namespaced extension. */
    public static function relationshipIsValid(?string $relationship): bool
    {
        if ($relationship === null) {
            return false;
        }
        if (in_array($relationship, self::CORE_RELATIONSHIPS, true)) {
            return true;
        }

        return preg_match('/^[a-z][a-z0-9_-]*[:.][a-z][a-z0-9_-]*$/', $relationship) === 1;
    }
}
