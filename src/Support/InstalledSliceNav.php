<?php

declare(strict_types=1);

namespace LaraSlice\Support;

use Illuminate\Support\Facades\Route;
use LaraSlice\Core\Lifecycle\SliceLifecycleMachine;
use LaraSlice\Core\Lifecycle\SliceLifecycleRegistry;
use LaraSlice\Core\Security\Access;

/**
 * Core nav-contribution and RBAC surface for installed marketplace slices.
 *
 * - Derived solely from SliceLifecycleRegistry::activeSlices() (`state === 'active'`).
 * - Behind config toggles: laraslice.lifecycle.enabled && laraslice.nav.installed_group.
 * - Staff role never sees the Installed slices group or opens slice views.
 * - Inspector (session inspector_mode or role=inspector) is read-only (can view, cannot uninstall).
 * - Uninstall allowed only for Super Admin / School Admin (not in Inspector mode).
 */
final class InstalledSliceNav
{
    public static function enabled(): bool
    {
        return (bool) self::cfg('laraslice.lifecycle.enabled', true)
            && (bool) self::cfg('laraslice.nav.installed_group', true);
    }

    public static function groupLabel(): string
    {
        return (string) self::cfg('laraslice.nav.installed_group_label', 'Installed Slices');
    }

    public static function userRole(mixed $user): string
    {
        if (! is_object($user)) {
            return '';
        }

        return strtolower(trim((string) ($user->role ?? '')));
    }

    public static function isInspector(mixed $user): bool
    {
        if (! is_object($user)) {
            return false;
        }
        if (self::userRole($user) === 'inspector') {
            return true;
        }
        try {
            if (function_exists('app') && app()->bound('session.store') && session('inspector_mode')) {
                return true;
            }
        } catch (\Throwable) {
        }

        return false;
    }

    /**
     * Staff role cannot see the Installed slices group or open slice views.
     * Inspector (read-only) and all non-staff roles can view.
     */
    public static function canView(mixed $user): bool
    {
        if (! is_object($user)) {
            return false;
        }
        $role = self::userRole($user);
        if ($role === 'staff') {
            return false;
        }
        if ($role !== '') {
            return true;
        }

        return Access::isSuperAdmin($user) || Access::isSuperDev($user);
    }

    /**
     * Uninstall allowed ONLY for Super Admin / School Admin, and NEVER in Inspector Mode.
     */
    public static function canUninstall(mixed $user): bool
    {
        if (! is_object($user) || self::isInspector($user)) {
            return false;
        }
        $role = self::userRole($user);
        if (in_array($role, ['super_admin', 'super-admin', 'school_admin'], true)) {
            return true;
        }

        return $role === '' && Access::isSuperAdmin($user);
    }

    /**
     * @return list<array{name: string, slug: string, title: string, label: string, url: string, icon: string, version: string, installed: bool}>
     */
    public static function items(mixed $user, ?SliceLifecycleRegistry $registry = null): array
    {
        if (! self::enabled() || ! self::canView($user)) {
            return [];
        }

        $registry ??= self::resolveRegistry();
        $prefix = trim((string) self::cfg('laraslice.lifecycle.route_prefix', 'installed-slices'), '/');
        $items = [];

        foreach ($registry->activeSlices() as $record) {
            $name = (string) ($record['name'] ?? '');
            $slug = (string) ($record['slug'] ?? SliceLifecycleMachine::slugFor($name));
            $decl = $registry->declaration($name) ?? [];
            $label = (string) ($decl['label'] ?? SliceLifecycleMachine::labelFor($name, $decl));
            $url = self::sliceUrl($slug, $prefix);

            $items[] = [
                'name' => $name,
                'slug' => $slug,
                'title' => $label,
                'label' => $label,
                'url' => $url,
                'icon' => (string) ($decl['icon'] ?? 'package'),
                'version' => (string) ($record['version'] ?? ''),
                'installed' => true,
            ];
        }

        return $items;
    }

    /**
     * @return ?array{title: string, installed: bool, items: list<array<string, mixed>>}
     */
    public static function group(mixed $user, ?SliceLifecycleRegistry $registry = null): ?array
    {
        $items = self::items($user, $registry);
        if ($items === []) {
            return null;
        }

        return [
            'title' => self::groupLabel(),
            'installed' => true,
            'items' => $items,
        ];
    }

    /**
     * Build a navMain array suitable for NavHtml::mobileBottomNav() from a host's
     * primary destinations plus any active installed slices (which never auto-join
     * the bottom bar and instead stay in the More sheet).
     *
     * @param  list<array{title: string, url: string, icon?: string}>  $primaryDestinations
     * @return array<int, array{title: string, installed?: bool, items: array<int, array<string, mixed>>}>
     */
    public static function mobileNavStructure(
        array $primaryDestinations,
        mixed $user,
        ?SliceLifecycleRegistry $registry = null,
        ?array $moreDestination = null,
    ): array {
        $navMain = [];
        foreach (array_slice($primaryDestinations, 0, 4) as $dest) {
            $navMain[] = [
                'title' => (string) ($dest['title'] ?? ''),
                'items' => [[
                    'title' => (string) ($dest['title'] ?? ''),
                    'url' => (string) ($dest['url'] ?? ''),
                    'icon' => (string) ($dest['icon'] ?? 'circle'),
                ]],
            ];
        }

        if ($moreDestination !== null) {
            $navMain[] = [
                'title' => (string) ($moreDestination['group'] ?? 'More'),
                'items' => [[
                    'title' => (string) ($moreDestination['title'] ?? 'More'),
                    'url' => (string) ($moreDestination['url'] ?? '/more'),
                    'icon' => (string) ($moreDestination['icon'] ?? 'menu'),
                ]],
            ];
        }

        $installedGroup = self::group($user, $registry);
        if ($installedGroup !== null) {
            $navMain[] = $installedGroup;
        }

        return $navMain;
    }

    private static function sliceUrl(string $slug, string $prefix): string
    {
        try {
            if (function_exists('app') && app()->bound('router') && Route::has('laraslice.installed_slices.show')) {
                return route('laraslice.installed_slices.show', ['slice' => $slug]);
            }
        } catch (\Throwable) {
        }

        return '/'.$prefix.'/'.$slug;
    }

    private static function resolveRegistry(): SliceLifecycleRegistry
    {
        try {
            if (function_exists('app') && app()->bound(SliceLifecycleRegistry::class)) {
                return app(SliceLifecycleRegistry::class);
            }
        } catch (\Throwable) {
        }

        return new SliceLifecycleRegistry();
    }

    private static function cfg(string $key, mixed $default = null): mixed
    {
        try {
            return function_exists('config') && app()->bound('config') ? config($key, $default) : $default;
        } catch (\Throwable) {
            return $default;
        }
    }
}
