<?php

namespace LaraSlice\Slices\Party\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
// KNOWN-DEFERRED boundary coupling (owner hybrid decision,
// 10 Dec 2026): Party→Users imports stay until the identity
// decision at INSANIFI start. See SliceBoundaryTest deferrals.
use LaraSlice\Slices\Users\Models\User;

/**
 * The 1:1 link between a principal (Users) and its Person party
 * (invariant P-I2). Both columns are unique. The row is ABSENT —
 * not null-forced — when the Party slice is inactive (Mode A) or
 * the party has no login (Mode C).
 */
class PartyPrincipal extends Model
{
    use SoftDeletes;

    protected $table = 'party_principals';

    protected $primaryKey = 'party_id';

    public $incrementing = false;

    protected $fillable = [
        'party_id',
        'principal_id',
        'revision',
    ];

    protected $casts = [
        'revision' => 'integer',
    ];

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id');
    }

    public function principal(): BelongsTo
    {
        return $this->belongsTo(User::class, 'principal_id');
    }
}
