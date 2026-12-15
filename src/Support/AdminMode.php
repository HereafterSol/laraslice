<?php

namespace LaraSlice\Support;

use LaraSlice\Core\Security\Access;

/**
 * Admin Mode / Business Mode (owner directive 10 Dec 2026).
 *
 * Framework/core slices and system settings live behind ONE
 * mode switch at the top of the sidebar. Business mode shows
 * the core business navigation only; Admin mode shows a
 * separate grouped system sidebar (People & Access · System ·
 * Data). The mode lives in the session and resets on logout
 * (standard session invalidation). Entering Admin mode is
 * audit-logged by AdminModeController. Every seat implements
 * the same contract; core screens render in the project's
 * design tokens, never a foreign admin theme.
 */
final class AdminMode
{
    public const SESSION_KEY = 'laraslice.mode';

    public const BUSINESS = 'business';

    public const ADMIN = 'admin';

    /** Full admin: super-admin / super-dev platform grant. */
    public static function isFullAdmin(mixed $user): bool
    {
        return $user !== null
            && (Access::isSuperAdmin($user) || Access::isSuperDev($user));
    }

    /**
     * Who may see the switch at all. Super roles get the full
     * system sidebar; a tenant/school admin holding the
     * declared admin.mode permission gets a scoped Admin mode
     * (People & Access only). Staff roles see no switch.
     */
    public static function canUse(mixed $user): bool
    {
        if ($user === null) {
            return false;
        }
        if (self::isFullAdmin($user)) {
            return true;
        }

        return Access::allows($user, 'admin.mode');
    }

    /** Current mode for this session; never admin without permission. */
    public static function current(mixed $user): string
    {
        if (! self::canUse($user)) {
            return self::BUSINESS;
        }

        return session(self::SESSION_KEY) === self::ADMIN
            ? self::ADMIN
            : self::BUSINESS;
    }

    /**
     * Grouped system sidebar built from the navigable slices:
     * known core-slice surfaces are filed under People & Access,
     * System, or Data by label/url. Slices that match nothing
     * stay business navigation. Scoped admins (non-super) only
     * receive People & Access.
     *
     * @param  array<int,array<string,mixed>>  $navSlices
     * @param  callable(array<string,mixed>):array<string,mixed>  $item  nav-item mapper
     * @return array<int,array{title:string,items:array<int,array<string,mixed>>}>
     */
    public static function groups(array $navSlices, callable $item, mixed $user): array
    {
        $map = [
            'People & Access' => ['user management', 'roles & permissions', '/admin/users', '/admin/roles', 'parties'],
            'System' => ['workflow engine', 'settings', 'audit', 'api tokens', 'webhooks', 'notifications', 'queues'],
            'Data' => ['data import', 'media', 'backup', 'export'],
        ];

        $grouped = [];
        foreach ($navSlices as $s) {
            // Core slices file by their declared contribution
            // (AdminContributions registry), never by substring
            // luck; the needle map remains only as a fallback
            // for host slices that mimic a system surface.
            $declared = AdminContributions::groupFor((string) ($s['name'] ?? ''));
            if ($declared !== null) {
                $grouped[$declared][] = $item($s);

                continue;
            }
            $haystack = strtolower(($s['label'] ?? $s['title'] ?? $s['name'] ?? '').' '.($s['url'] ?? ''));
            foreach ($map as $group => $needles) {
                foreach ($needles as $needle) {
                    if (str_contains($haystack, $needle)) {
                        $grouped[$group][] = $item($s);
                        break 2;
                    }
                }
            }
        }

        if (! self::isFullAdmin($user)) {
            $grouped = array_intersect_key($grouped, ['People & Access' => true]);
        }

        $out = [];
        foreach (array_keys($map) as $group) {
            if (! empty($grouped[$group])) {
                $out[] = ['title' => $group, 'items' => $grouped[$group]];
            }
        }

        return $out;
    }

    /** Is this slice a system (Admin mode) surface? */
    public static function isSystemSlice(array $s): bool
    {
        if (AdminContributions::isCoreSlice((string) ($s['name'] ?? ''))) {
            return true;
        }
        $haystack = strtolower(($s['label'] ?? $s['title'] ?? $s['name'] ?? '').' '.($s['url'] ?? ''));
        foreach (['user management', 'roles & permissions', '/admin/users', '/admin/roles', 'workflow engine', 'api tokens', 'webhooks', 'notifications', 'queues', 'data import'] as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return ! empty($s['core']);
    }
}
