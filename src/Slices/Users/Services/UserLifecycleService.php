<?php

namespace LaraSlice\Slices\Users\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LaraSlice\Core\Security\Access;
use LaraSlice\Slices\Users\Exceptions\UserLifecycleException;
use LaraSlice\Slices\Users\Models\User;

/**
 * The Users lifecycle state machine — the shipped implementation of
 * SliceContract slices/users spec.md §2/§3 (audit item B12).
 *
 * This service is the authority for lifecycle operations on a
 * principal: every transition is checked against the declared
 * table (legal moves + actor kinds), stamped atomically with the
 * acting actor and instant (C5 rule 8), guarded by the expected
 * revision (R4) and, for purge, by the application's declared
 * retention condition (R7). A rejected transition changes nothing.
 *
 * Mapping to the shipped schema (see PARITY.md): the declaration's
 * `identity_key` is the shipped `users.email`; the declaration's
 * profile fields (display name / avatar) live on `users.name` /
 * `users.avatar_url`, and the shipped profile row is `user_details`
 * (enterprise fields — the declaration's locale / timezone columns
 * do not exist in the shipped schema, so the scrub covers every
 * profile field that does exist).
 *
 * "Privileged principal" is application policy per spec §2; here it
 * resolves through the framework's platform grant — the super-admin
 * / super-dev roles via {@see Access} — the same concept
 * UserSliceService::guardRoleAssignment() already uses.
 *
 * Retention condition (R7): read from config key
 * `laraslice.users.purge_retention`. Supported declarations:
 *   - a Closure(User): bool — the application's own policy hook;
 *   - ['min_anonymised_days' => int] — purge once the principal has
 *     been anonymised for at least that many days.
 * The day count may also be set operationally in the Settings
 * workspace (Users section) — see UserRetentionSettings; a
 * declared Closure always outranks it. Anything else —
 * including no declaration at all — means the condition does
 * not hold and purge is rejected (fail closed).
 */
class UserLifecycleService
{
    /** Declared states (spec §2), in lifecycle order. */
    public const STATES = ['invited', 'active', 'suspended', 'deactivated', 'anonymised', 'purged'];

    /**
     * Legal transitions: from => [ to => actor kinds ] (spec §2
     * table). Actor kinds: subject (the principal themself),
     * privileged (platform grant), system (import / seed / erasure
     * procedure). No other transition is legal: in particular no
     * exit from anonymised except purge, none from purged, and no
     * direct active → anonymised / active → purged — deactivation
     * is the mandatory antechamber.
     */
    public const TRANSITIONS = [
        'invited' => [
            'active' => ['subject', 'privileged'],
            'deactivated' => ['subject', 'privileged'],
        ],
        'active' => [
            'suspended' => ['privileged'],
            'deactivated' => ['subject', 'privileged'],
        ],
        'suspended' => [
            'active' => ['privileged'],
            'deactivated' => ['subject', 'privileged'],
        ],
        'deactivated' => [
            'active' => ['subject', 'privileged'],
            'anonymised' => ['privileged', 'system'],
        ],
        'anonymised' => [
            'purged' => ['privileged', 'system'],
        ],
        'purged' => [],
    ];

    /** Principal payload columns NULLed by purge (R7), when present. */
    private const PURGE_NULLABLE_PAYLOAD = [
        'name', 'email', 'password', 'avatar_url', 'gender', 'phone',
        'remember_token', 'email_verified_at', 'mfa_secret',
        'mfa_confirmed_at', 'last_login_at', 'last_login_ip', 'locked_until',
    ];

    /** Shipped profile fields scrubbed by anonymisation (R6). */
    private const PROFILE_SCRUB = [
        'employee_id', 'department', 'designation', 'cnic', 'dob', 'address',
    ];

    /**
     * The deterministic, non-reversible tombstone identity key (R6):
     * derived from the principal id only, containing no personal
     * data. Replaces `identity_key` (the shipped `email`) on
     * anonymisation, releasing the original key.
     */
    public static function tombstoneIdentityKey(int $id): string
    {
        return 'tombstone-'.hash('sha256', 'laraslice-users-tombstone:'.$id).'@tombstone.invalid';
    }

    /** Whether a purge retention condition is declared at all (R7). */
    public static function retentionDeclared(): bool
    {
        $declared = config('laraslice.users.purge_retention');

        return $declared instanceof \Closure
            || UserRetentionSettings::minAnonymisedDays() !== null;
    }

    /** Whether the declared retention condition holds for this principal (R7). */
    public static function retentionConditionMet(User $user): bool
    {
        $declared = config('laraslice.users.purge_retention');

        if ($declared instanceof \Closure) {
            return (bool) $declared($user);
        }

        $days = UserRetentionSettings::minAnonymisedDays();
        if ($days !== null) {
            return $user->anonymised_at !== null
                && $user->anonymised_at->copy()->addDays($days)->lessThanOrEqualTo(now());
        }

        return false; // undeclared or unrecognised: fail closed
    }

    /**
     * Perform a lifecycle transition on a principal.
     *
     * @param  ?User  $actor  the acting principal; null is only
     *                        acceptable together with $asSystem.
     * @param  ?int  $expectedRevision  optimistic-concurrency guard (R4)
     *
     * @throws UserLifecycleException on any rejection — nothing is written.
     */
    public function transition(User $user, string $to, ?User $actor = null, ?int $expectedRevision = null, bool $asSystem = false): User
    {
        [$actorKind, $actorRef] = $this->resolveActor($user, $actor, $asSystem);

        $from = (string) $user->status;
        $allowedKinds = self::TRANSITIONS[$from][$to] ?? null;
        if ($allowedKinds === null) {
            throw UserLifecycleException::conflict(
                'users.illegal_transition',
                "A principal cannot move from {$from} to {$to}.",
            );
        }
        if (! in_array($actorKind, $allowedKinds, true)) {
            throw UserLifecycleException::forbidden(
                'users.actor_not_permitted',
                "A {$actorKind} actor cannot move a principal from {$from} to {$to}.",
            );
        }
        if ($expectedRevision !== null && $expectedRevision !== (int) ($user->revision ?? 1)) {
            throw UserLifecycleException::conflict(
                'users.stale_revision',
                'That principal has changed since you loaded it. Reload and try again.',
            );
        }
        if ($to === 'purged' && ! self::retentionConditionMet($user)) {
            throw UserLifecycleException::conflict(
                'users.purge_gate',
                'The declared retention condition for purge does not hold for this principal.',
            );
        }

        return DB::transaction(function () use ($user, $from, $to, $actorRef) {
            $now = now();

            // R9 backfill: a row that entered `invited` before the
            // machine existed carries no instant; its creation is
            // the earliest honest value, stamped once here.
            if ($from === 'invited' && $user->invited_at === null) {
                $user->invited_at = $user->created_at ?? $now;
            }

            if ($to === 'active' && $user->activated_at === null) {
                $user->activated_at = $now; // first entry only (R9)
            }

            if ($to === 'anonymised') {
                $user->anonymised_at = $now;
                $user->email = self::tombstoneIdentityKey((int) $user->id);
                $user->name = '';
                $user->avatar_url = null;
                $this->scrubProfile($user);
            }

            if ($to === 'purged') {
                $user->purged_at = $now;
                $user->detail()->delete(); // profile row deleted outright (R7)
                foreach (self::PURGE_NULLABLE_PAYLOAD as $column) {
                    if (Schema::hasColumn('users', $column)) {
                        $user->{$column} = null;
                    }
                }
                if (Schema::hasColumn('users', 'mfa_channel')) {
                    $user->mfa_channel = 'none';
                }
                if (Schema::hasColumn('users', 'failed_attempts')) {
                    $user->failed_attempts = 0;
                }
            }

            $user->status = $to;
            $user->status_actor = $actorRef;
            $user->status_changed_at = $now;
            $user->revision = (int) ($user->revision ?? 1) + 1;
            $user->save();

            return $user->fresh();
        });
    }

    /** Scrub the profile row in place (R6); the row itself survives anonymisation. */
    private function scrubProfile(User $user): void
    {
        $detail = $user->detail;
        if ($detail === null) {
            return;
        }

        $scrub = [];
        foreach (self::PROFILE_SCRUB as $column) {
            if (Schema::hasColumn('user_details', $column)) {
                $scrub[$column] = null;
            }
        }
        if (Schema::hasColumn('user_details', 'revision')) {
            $scrub['revision'] = (int) ($detail->revision ?? 1) + 1; // R4: either table's modification counts
        }

        $detail->forceFill($scrub)->save();
    }

    /**
     * Resolve the acting actor to its kind + canonical reference
     * (C1). An operation whose actor cannot be resolved fails
     * closed with the pinned actor.unresolvable message (spec §5).
     *
     * @return array{0: string, 1: string} [kind, reference]
     */
    private function resolveActor(User $subject, ?User $actor, bool $asSystem): array
    {
        if ($asSystem) {
            return ['system', 'system'];
        }
        if ($actor === null || $actor->id === null) {
            throw UserLifecycleException::unauthenticated(
                'actor.unresolvable',
                "The operation's actor cannot be resolved.",
            );
        }
        if ((int) $actor->id === (int) $subject->id) {
            return ['subject', 'principal:'.$actor->id];
        }
        if (Access::isSuperAdmin($actor) || Access::isSuperDev($actor)) {
            return ['privileged', 'principal:'.$actor->id];
        }

        return ['other', 'principal:'.$actor->id];
    }
}
