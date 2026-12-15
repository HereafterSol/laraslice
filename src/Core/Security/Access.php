<?php

namespace LaraSlice\Core\Security;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LaraSlice\Core\Audit\AuditLogger;

/**
 * Single source of truth for LaraSlice super-admin, super-dev and permission checks.
 *
 * Super-admin status comes only from holding the `super-admin` role slug.
 * Developer status comes only from holding the `super-dev` role slug.
 * There is deliberately no email- or id-based shortcut.
 *
 * Personas:
 * - super-dev    → Platform developer. Studio/platform access by default
 *                  (laraslice.access.super_dev_scope = 'platform'); business
 *                  abilities are NOT granted unless the host explicitly
 *                  sets the scope to 'all' (legacy whole-system master key).
 *                  Immune to legacy data ports (ETL never wipes auth tables).
 * - super-admin  → Business administrator. Whole-system access via permissions.
 * - end user     → Scoped access via assigned roles/permissions only.
 */
final class Access
{
    public const SUPER_ADMIN_ROLE = 'super-admin';

    public const SUPER_DEV_ROLE = 'super-dev';

    /** Ability prefixes a super-dev may reach under the default platform scope. */
    public const SUPER_DEV_PLATFORM_PREFIXES = [
        'studio.', 'system.', 'users.', 'user.', 'roles.', 'role.',
        'permissions.', 'permission.', 'ai.', 'platform.',
    ];

    /** 'platform' (default, secure) or 'all' (legacy whole-system master key). */
    public static function superDevScope(): string
    {
        $scope = (string) config('laraslice.access.super_dev_scope', 'platform');

        return $scope === 'all' ? 'all' : 'platform';
    }

    public static function abilityIsPlatform(string $ability): bool
    {
        foreach (self::SUPER_DEV_PLATFORM_PREFIXES as $prefix) {
            if (str_starts_with($ability, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /** Whether the platform grant applies to this user for this ability. */
    public static function platformGrantApplies(mixed $user, string $ability): bool
    {
        if (self::isSuperAdmin($user)) {
            return true;
        }

        return self::isSuperDev($user)
            && (self::superDevScope() === 'all' || self::abilityIsPlatform($ability));
    }

    /**
     * Ability checks currently on the stack, keyed by
     * user-identity + ability. The host fallback in allows()
     * calls $user->can(), which re-enters the provider's
     * Gate::before bridge and therefore allows() itself for the
     * same user + ability; without this guard that cycle is
     * unbounded for any host user model without the
     * HasSlicePermissions trait (every Laravel Authenticatable
     * has can(), trait or not) and the request hangs. A nested
     * check for the same user + ability answers false here so
     * Gate::before returns null and Laravel evaluates the host's
     * own Gate definition/policy — which is what the fallback
     * exists to reach. Checks for a different ability (a host
     * definition consulting another ability) are unaffected.
     * Entries are always removed in a finally block, so no state
     * survives the check (Octane/long-running safe).
     *
     * @var array<string, true>
     */
    private static array $evaluating = [];

    public static function isSuperAdmin(mixed $user): bool
    {
        if (! is_object($user)) {
            return false;
        }

        if (method_exists($user, 'hasRole')) {
            return (bool) $user->hasRole(self::SUPER_ADMIN_ROLE);
        }

        if (method_exists($user, 'isSuperAdmin')) {
            return (bool) $user->isSuperAdmin();
        }

        // Host user models without the HasSlicePermissions trait
        if (! isset($user->id)) {
            return false;
        }

        try {
            if (! Schema::hasTable('role_user') || ! Schema::hasTable('roles')) {
                return false;
            }

            return DB::table('role_user')
                ->join('roles', 'role_user.role_id', '=', 'roles.id')
                ->where('role_user.user_id', $user->id)
                ->where('roles.slug', self::SUPER_ADMIN_ROLE)
                ->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    public static function isSuperDev(mixed $user): bool
    {
        if (! is_object($user)) {
            return false;
        }

        if (method_exists($user, 'hasRole')) {
            return (bool) $user->hasRole(self::SUPER_DEV_ROLE);
        }

        if (method_exists($user, 'isSuperDev')) {
            return (bool) $user->isSuperDev();
        }

        // Host user models without the HasSlicePermissions trait
        if (! isset($user->id)) {
            return false;
        }

        try {
            if (! Schema::hasTable('role_user') || ! Schema::hasTable('roles')) {
                return false;
            }

            return DB::table('role_user')
                ->join('roles', 'role_user.role_id', '=', 'roles.id')
                ->where('role_user.user_id', $user->id)
                ->where('roles.slug', self::SUPER_DEV_ROLE)
                ->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * True when the user holds at least one of the abilities.
     *
     * G3 regularisation (9 Dec 2026; C1 rule 6, C7 rule 6, Roles
     * R6 "super-admin is a policy, never a bypass"): the super
     * roles no longer short-circuit this method. They are evaluated
     * as a declared PLATFORM GRANT inside the same pipeline as
     * every other grant:
     *   1. a per-person revoke wins over everything (deny
     *      precedence — it binds platform personas too);
     *   2. a per-person grant allows;
     *   3. the platform grant (super-admin / super-dev role)
     *      allows — except that abilities the host declares
     *      sensitive (laraslice.access.step_up_abilities) also
     *      require a fresh step-up (PA-R8); a platform grant that
     *      decides the outcome is written to the audit trail;
     *   4. ordinary role permissions.
     *
     * @param  string|array<int, string>  $abilities
     */
    public static function allows(mixed $user, string|array $abilities): bool
    {
        if (! is_object($user)) {
            return false;
        }

        foreach ((array) $abilities as $ability) {
            $ability = (string) $ability;
            // Re-entrancy guard (see $evaluating): a nested check
            // for the same user + ability — the Gate::before
            // bridge re-entering via the $user->can() fallback
            // below — must not recurse. Answering false for this
            // ability lets Gate::before return null so the host
            // definition/policy decides, exactly once.
            $guardKey = self::guardKey($user, $ability);
            if (isset(self::$evaluating[$guardKey])) {
                continue;
            }
            self::$evaluating[$guardKey] = true;
            try {
                // Per-person overrides (PermissionOverrides): a
                // revoke wins over every grant for this ability —
                // including the platform grant; a grant adds to them.
                if (PermissionOverrides::revokes($user, $ability)) {
                    continue;
                }
                if (PermissionOverrides::grants($user, $ability)) {
                    return true;
                }
                if (self::platformGrantApplies($user, $ability)) {
                    if (self::stepUpSatisfied($ability)) {
                        self::auditPlatformGrant($user, $ability);

                        return true;
                    }

                    continue;
                }
                if (method_exists($user, 'hasPermission')) {
                    if ($user->hasPermission($ability)) {
                        return true;
                    }
                } elseif (method_exists($user, 'can') && $user->can($ability)) {
                    // Host user models without the trait fall back
                    // to their own Gate definitions. Safe only
                    // under the guard above: can() re-enters
                    // Gate::before → allows() for this same
                    // user + ability, which the guard answers
                    // false so the host definition is evaluated.
                    return true;
                }
            } finally {
                unset(self::$evaluating[$guardKey]);
            }
        }

        return false;
    }

    /**
     * Identity key for the re-entrancy guard: the user's class
     * plus its id when it has one (the same person re-fetched as
     * a second instance is still the same check), otherwise the
     * object itself.
     */
    private static function guardKey(object $user, string $ability): string
    {
        $identity = isset($user->id) && $user->id !== null && $user->id !== ''
            ? get_class($user).'#'.$user->id
            : get_class($user).'@'.spl_object_id($user);

        return $identity.'|'.$ability;
    }

    /**
     * Whether the step-up requirement for an ability is satisfied.
     * Abilities not declared sensitive need no step-up. A declared
     * sensitive ability requires a step-up marker fresher than
     * laraslice.access.step_up_freshness_minutes (default 15),
     * recorded by markStepUp() when the second factor verifies.
     * Fails closed when no session is available.
     */
    public static function stepUpSatisfied(string $ability): bool
    {
        $sensitive = (array) config('laraslice.access.step_up_abilities', []);
        if (! in_array($ability, $sensitive, true)) {
            return true;
        }

        try {
            $at = session('laraslice.step_up_at');
            if (! is_numeric($at)) {
                return false;
            }
            $freshness = (int) config('laraslice.access.step_up_freshness_minutes', 15);

            return (time() - (int) $at) <= $freshness * 60;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Whether ANY step-up is fresh in this session (ability-agnostic).
     * Self-service security actions (disable TOTP, recovery codes,
     * device code, passkey enrol/revoke, email change) require this
     * or an inline password/TOTP re-auth -- a hijacked session alone
     * must not be able to strip the account's factors.
     */
    public static function stepUpFresh(): bool
    {
        try {
            $at = session('laraslice.step_up_at');
            if (! is_numeric($at)) {
                return false;
            }
            $freshness = (int) config('laraslice.access.step_up_freshness_minutes', 15);

            return (time() - (int) $at) <= $freshness * 60;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Record a completed step-up (second-factor verification) for
     * the current session. Host MFA flows call this after the
     * factor verifies; sensitive abilities then pass
     * stepUpSatisfied() inside the freshness window.
     */
    public static function markStepUp(): void
    {
        try {
            session(['laraslice.step_up_at' => time()]);
        } catch (\Throwable) {
            // No session: the step-up simply does not persist.
        }
    }

    /**
     * A platform grant that decides an authorisation is itself
     * auditable (C7 rule 5 shape). Never allowed to break the check
     * it annotates.
     */
    private static function auditPlatformGrant(mixed $user, string $ability): void
    {
        try {
            AuditLogger::record([
                'slice' => 'security',
                'action' => 'access.platform_grant',
                'actor_id' => $user->id ?? null,
                'metadata' => ['ability' => $ability, 'via' => 'platform-grant'],
            ]);
        } catch (\Throwable) {
            // Auditing annotates the grant; it must never mask it.
        }
    }

    /**
     * The scope layer (Option B): how much of a permission's
     * records the user may reach — 'all', 'both', 'owned',
     * 'added' or 'none'. Mirrors the source systems' model:
     * every grant row carries a permission type, resolved
     * BY NAME (type ids differ across installs).
     *
     * Widest scope wins across the user's roles; 'added'
     * from one role and 'owned' from another merge to
     * 'both'. A grant row with no type (NULL, or the scope
     * schema not yet migrated) is a legacy grant and counts
     * as 'all', so pre-scope installs behave as before.
     * Per-person overrides: a revoke forces 'none' (it binds
     * super roles too — G3 deny precedence), a grant confers
     * 'all'. Super roles otherwise resolve to 'all'.
     */
    public static function scopeFor(mixed $user, string $ability): string
    {
        if (! is_object($user) || ! isset($user->id)) {
            return 'none';
        }

        try {
            // Deny precedence binds platform personas too (G3):
            // a per-person revoke forces 'none' even for supers.
            if (PermissionOverrides::revokes($user, $ability)) {
                return 'none';
            }
        } catch (\Throwable) {
            // No override store: fall through to the grant layers.
        }

        if (self::platformGrantApplies($user, $ability)) {
            return 'all';
        }

        try {
            if (PermissionOverrides::grants($user, $ability)) {
                return 'all';
            }

            // Per-user permission types (the employee hub's
            // Permissions tab): a customised value for this
            // person wins over their roles' grants — the
            // source systems' model, where the per-user row
            // is the operative grant for that permission. The
            // read degrades to "no customisation" when its
            // store is unavailable (UserPermissionTypes).
            $customised = UserPermissionTypes::typeForSlug((int) $user->id, $ability);
            if ($customised !== null) {
                return $customised;
            }

            if (! Schema::hasTable('role_user') || ! Schema::hasTable('permission_role') || ! Schema::hasTable('permissions')) {
                return self::allows($user, $ability) ? 'all' : 'none';
            }

            $hasScope = Schema::hasTable('permission_types')
                && Schema::hasColumn('permission_role', 'permission_type_id');

            $query = DB::table('permission_role')
                ->join('role_user', 'role_user.role_id', '=', 'permission_role.role_id')
                ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
                ->where('role_user.user_id', $user->id)
                ->where('permissions.slug', $ability);

            if ($hasScope) {
                $rows = $query
                    ->leftJoin('permission_types', 'permission_types.id', '=', 'permission_role.permission_type_id')
                    ->pluck('permission_types.name');
            } else {
                $rows = $query->pluck('permission_role.permission_id')
                    ->map(fn () => null);
            }

            $scope = 'none';
            foreach ($rows as $typeName) {
                $grantScope = $typeName === null ? 'all' : (string) $typeName;
                $scope = self::widerScope($scope, $grantScope);
            }

            return $scope;
        } catch (\Throwable) {
            return self::allows($user, $ability) ? 'all' : 'none';
        }
    }

    /**
     * The wider of two scopes. Rank: none < added = owned
     * < both < all; added + owned widen to both.
     */
    public static function widerScope(string $a, string $b): string
    {
        $rank = ['none' => 0, 'added' => 1, 'owned' => 1, 'both' => 2, 'all' => 3];
        $ra = $rank[$a] ?? 0;
        $rb = $rank[$b] ?? 0;
        if ($ra !== $rb) {
            return $ra > $rb ? $a : $b;
        }

        return ($a === 'added' && $b === 'owned') || ($a === 'owned' && $b === 'added')
            ? 'both'
            : $a;
    }
}
