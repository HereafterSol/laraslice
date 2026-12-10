<?php

namespace LaraSlice\Core\Security;

use Illuminate\Database\Eloquent\Model;

/**
 * A below-floor / legacy credential verifier held in quarantine
 * (P-BROWNFIELD B8): verify-only, never usable by the ordinary auth
 * path, upgraded at first successful login (B9) and dead after its
 * source's sunset instant (B10). Its presence is an open finding in
 * the port's conformance evidence until none remain.
 */
class QuarantinedVerifier extends Model
{
    protected $table = 'laraslice_quarantined_verifiers';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'verifier',
        'algorithm',
        'source',
        'sunset_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'sunset_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function sunsetPassed(): bool
    {
        return $this->sunset_at !== null && $this->sunset_at->isPast();
    }
}
