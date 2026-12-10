<?php

declare(strict_types=1);

namespace LaraSlice\Wizard;

use LaraSlice\Core\Governance\StudioRbac;
use LaraSlice\Core\Security\Access;

/**
 * Phase 0 — the Studio's single gate helper.
 *
 * Every Studio surface (HTTP middleware, controllers, the MCP
 * server) asks THIS class instead of hand-rolling its own
 * `Access::allows($user, [$perm, 'studio.*'])` — four copies of
 * that expression had already drifted into the codebase.
 *
 * Rules encoded here:
 *  - D15/D18 invariant: forbidden abilities (`studio.promote`, `studio.deploy`,
 *    `studio.marketplace.open`) are ALWAYS denied regardless of mode or persona.
 *  - enforced / team mode (config `laraslice.studio.enforced` or `team_mode`):
 *    resolves explicit PermissionOverrides, platform personas, named grants,
 *    and the 7-role team RBAC matrix (`StudioRbac`).
 *  - project freeze (Decision 13/16 kill-switch tier 2): config
 *    flag or a `FROZEN` file in storage/app/laraslice/ — while
 *    frozen, every write surface refuses.
 *  - environment allowlist (Decision 14): Studio routes only
 *    register in `laraslice.wizard.allowed_environments`.
 *  - production-DSN guard: if the default DB host is declared a
 *    production host, Studio refuses to boot at all.
 */
final class StudioPermissions
{
    public static function allows(mixed $user, string $permission): bool
    {
        if (in_array($permission, StudioRbac::FORBIDDEN_ABILITIES, true)) {
            return false;
        }

        if (! self::enforced() && ! self::teamMode()) {
            return Access::allows($user, [$permission, 'studio.*']);
        }

        // Enforced / team mode: exact grants only (plus 7-role StudioRbac).
        // The permission trait's wildcard expansion (`studio.*`) must NOT decide here.
        if (! is_object($user)) {
            return false;
        }
        if (\LaraSlice\Core\Security\PermissionOverrides::revokes($user, $permission)) {
            return false;
        }
        if (\LaraSlice\Core\Security\PermissionOverrides::grants($user, $permission)) {
            return true;
        }
        // Platform personas still resolve through Access's own
        // pipeline (step-up + audit), never through wildcards.
        if (Access::isSuperAdmin($user) || Access::isSuperDev($user)) {
            return Access::allows($user, [$permission]);
        }
        if (method_exists($user, 'getAllPermissions')) {
            foreach ($user->getAllPermissions() as $held) {
                if (($held->slug ?? null) === $permission || ($held->name ?? null) === $permission) {
                    return true;
                }
            }
        }
        if (method_exists($user, 'roles')) {
            $roles = $user->relationLoaded('roles') ? $user->roles : $user->roles()->get();
            foreach ($roles as $role) {
                $slug = (string) ($role->slug ?? $role->name ?? '');
                if ($slug !== '' && StudioRbac::legacyAbilityMatches($slug, $permission)) {
                    return true;
                }
            }
        }

        return false;
    }

    public static function teamMode(): bool
    {
        return (bool) config('laraslice.studio.team_mode', false);
    }

    public static function enforced(): bool
    {
        return (bool) config('laraslice.studio.enforced', false);
    }

    public static function frozen(): bool
    {
        if ((bool) config('laraslice.studio.frozen', false)) {
            return true;
        }

        return is_file(storage_path('app/laraslice/FROZEN'));
    }

    public static function environmentAllowed(): bool
    {
        $allowed = config('laraslice.wizard.allowed_environments', ['local', 'development', 'testing']);

        return in_array(app()->environment(), (array) $allowed, true);
    }

    public static function productionDsnMatches(): bool
    {
        $hosts = (array) config('laraslice.studio.production_hosts', []);
        if ($hosts === []) {
            return false;
        }
        $default = (string) config('database.default', '');
        $host = (string) config("database.connections.{$default}.host", '');

        return $host !== '' && in_array($host, $hosts, true);
    }

    /** The Phase 0 role skeleton (Decision 15: no Promote role). */
    public static function rolePermission(string $role): ?string
    {
        $roles = (array) config('laraslice.studio.roles', []);

        return isset($roles[$role]) ? (string) $roles[$role] : null;
    }
}
