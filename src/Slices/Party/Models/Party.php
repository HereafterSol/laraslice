<?php

namespace LaraSlice\Slices\Party\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A Party — a Person or an Organization — is the identity root
 * (SliceContract Party slice, declaration 0.1.0). It stores who or
 * what someone IS; it never stores a credential (invariant P-I1).
 *
 * Lifecycle mirrors the Users discipline: active → suspended →
 * deactivated → anonymised → purged, deactivation being the
 * mandatory antechamber to being forgotten. Removal is
 * lifecycle-only; no cascade ever deletes a party (P-I3).
 */
class Party extends Model
{
    use SoftDeletes;

    protected $table = 'parties';

    protected $fillable = [
        'type',
        'subtype',
        'name',
        'status',
        'is_tenant',
        'status_actor',
        'status_changed_at',
        'anonymised_at',
        'purged_at',
        'revision',
    ];

    protected $casts = [
        'is_tenant' => 'boolean',
        'status_changed_at' => 'datetime',
        'anonymised_at' => 'datetime',
        'purged_at' => 'datetime',
        'revision' => 'integer',
    ];

    /** Legal lifecycle transitions (spec §2). */
    public const TRANSITIONS = [
        'active' => ['suspended', 'deactivated'],
        'suspended' => ['active', 'deactivated'],
        'deactivated' => ['active', 'anonymised'],
        'anonymised' => ['purged'],
        'purged' => [],
    ];

    public function principalLink(): HasOne
    {
        return $this->hasOne(PartyPrincipal::class, 'party_id');
    }

    /** Memberships where this party is the container (family, company). */
    public function memberships(): HasMany
    {
        return $this->hasMany(PartyMembership::class, 'container_party_id');
    }

    /** Memberships where this party is the member. */
    public function memberOf(): HasMany
    {
        return $this->hasMany(PartyMembership::class, 'member_party_id');
    }

    public function isPerson(): bool
    {
        return $this->type === 'person';
    }

    public function isOrganization(): bool
    {
        return $this->type === 'organization';
    }
}
