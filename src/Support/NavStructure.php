<?php

declare(strict_types=1);

namespace LaraSlice\Support;

use BladeUI\Icons\Factory;
use Illuminate\Support\Facades\Route;
use LaraSlice\Core\Security\Access;
use LaraSlice\Facades\LaraSlice;

/**
 * Navigation structure assembly (Stage C-1).
 *
 * Single source for the shell's navigation data: the starter
 * layout used to build $navMain inline in a @php block, which
 * meant nothing else — the command palette's lazy index, the
 * lazy sidebar-group endpoint — could reuse it. The build is
 * unchanged, only relocated:
 *
 *  - 'slices': the raw navigable slice list (palette source);
 *  - 'main':   grouped items for NavHtml (Workspace first,
 *              domain groups by lowest member order, then
 *              ungrouped, then core slices as Administration);
 *  - 'activeGroup': the domain group whose item or child URL
 *              best matches the current path — the shell ships
 *              that group expanded and every other domain
 *              group as a lazy shell (October-style context
 *              navigation), instead of the whole fleet's markup
 *              on every page.
 */
final class NavStructure
{
    /**
     * @return array{slices: array<int, array<string, mixed>>, main: array<int, array{title: string, items: array<int, array<string, mixed>>}>, activeGroup: ?string}
     */
    /**
     * Drop duplicate nav entries (same label + same URL path):
     * an app may carry the same slice twice (e.g. a ported copy
     * beside the original), but the sidebar must never render
     * it twice. First occurrence wins.
     *
     * @param  array<int, array<string, mixed>>  $slices
     * @return array<int, array<string, mixed>>
     */
    /**
     * Installed-slice marker (SliceContract §7.20 experimental):
     * a slice installed from a marketplace/registry/zip — declared
     * as `installed: true`, `source: marketplace|registry|zip`
     * (or a `registry:`/`zip:` prefixed source), or
     * `navigation.installed: true` — contributes its nav entry to
     * the one "Installed Slices" group instead of scattering
     * through domain groups. A slice that declares its own
     * navigation group keeps it (the installed group is the
     * default, not a cage); core/system slices never land here.
     * Visibility stays capability-gated upstream in
     * SliceManager::getNavigableSlices() (navigation.permission /
     * roles) — this only decides grouping.
     */
    public static function isInstalled(array $raw, array $navigation = []): bool
    {
        if (filter_var($raw['installed'] ?? $navigation['installed'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return true;
        }
        $source = strtolower(trim((string) ($raw['source'] ?? '')));

        return in_array($source, ['marketplace', 'registry', 'zip'], true)
            || str_starts_with($source, 'registry:')
            || str_starts_with($source, 'zip:');
    }

    public static function dedupeSlices(array $slices): array
    {
        $seen = [];
        $out = [];
        foreach ($slices as $s) {
            $label = strtolower(trim((string) ($s['label'] ?? $s['title'] ?? $s['name'] ?? '')));
            $path = trim((string) parse_url((string) ($s['url'] ?? ''), PHP_URL_PATH), '/');
            // Last segment: copies may sit under different
            // prefixes (/accounting/... vs /erp/accounting/...).
            $leaf = $path === '' ? '' : basename($path);
            $key = $label.'|'.$leaf;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $s;
        }

        return $out;
    }

    public static function build(): array
    {
        $slices = self::dedupeSlices(LaraSlice::getNavigableSlices());

        $sliceNavItem = static fn (array $s) => [
            'title' => $s['label'] ?? $s['title'] ?? $s['name'] ?? 'Slice',
            'url' => $s['url'],
            'icon' => self::resolveLucide($s['icon'] ?? 'box'),
            'order' => $s['order'] ?? 10,
            'section' => $s['section'] ?? null,
            'children' => array_map(static fn ($c) => [
                'title' => $c['label'],
                'url' => $c['url'],
            ], $s['children'] ?? []),
        ];

        // Slice Studio links only for users who may open it
        $canUseStudio = Route::has('laraslice.wizard') && auth()->check()
            && Access::allows(auth()->user(), 'studio.access');

        $workspaceItems = [
            ['title' => 'Dashboard', 'icon' => 'layout-dashboard', 'url' => (Route::has('dashboard') ? route('dashboard') : url('/')), 'children' => []],
        ];
        // My Profile: the signed-in user's own-record hub,
        // resolved by the framework from the slice that declares
        // a profile widget for their audience — present only when
        // the user actually has a record there.
        $ownProfileUrl = auth()->check() ? DashboardUi::ownRecordUrl() : null;
        if ($ownProfileUrl) {
            $workspaceItems[] = ['title' => 'My Profile', 'icon' => 'user', 'url' => $ownProfileUrl, 'children' => []];
        }
        if ($canUseStudio) {
            $workspaceItems[] = ['title' => 'Slice Studio', 'icon' => 'wand-2', 'url' => route('laraslice.wizard'), 'children' => []];
        }
        // Admin Mode / Business Mode (owner directive 10 Dec
        // 2026): system surfaces live behind the one mode
        // switch. Admin mode's sidebar is the grouped system
        // navigation only; business mode never shows it.
        $modeUser = auth()->user();
        $canAdminMode = AdminMode::canUse($modeUser);
        $mode = AdminMode::current($modeUser);
        if ($mode === AdminMode::ADMIN) {
            $adminMain = AdminMode::groups($slices, $sliceNavItem, $modeUser);

            return [
                'slices' => $slices,
                'main' => $adminMain,
                'activeGroup' => self::activeGroup($adminMain),
                'mode' => $mode,
                'canAdminMode' => $canAdminMode,
            ];
        }

        $navMain = [
            ['title' => 'Workspace', 'items' => $workspaceItems],
        ];

        // Domain slices first, then ungrouped app slices, then
        // LaraSlice's core slices under Administration. A group
        // named after the ungrouped bucket is treated as
        // ungrouped so it never appears twice.
        $navDomains = [];
        $navUngrouped = [];
        $navCore = [];
        $navInstalled = [];
        // §7.20 installed group: config toggle, default on.
        $installedGroup = (bool) config('laraslice.nav.installed_group', true);
        foreach ($slices as $s) {
            $grp = $s['group'] ?? null;
            if (! empty($s['core']) || AdminMode::isSystemSlice($s)) {
                // System surface: Admin mode only, never business.
                $navCore[] = $sliceNavItem($s);
            } elseif ($installedGroup && ! empty($s['installed'])
                && (! $grp || $grp === 'Vertical Slices' || $grp === ($s['domain'] ?? null))) {
                // Marketplace-installed slice without a group of
                // its own: the one Installed Slices group. An
                // explicitly declared group (≠ its domain default)
                // still wins.
                $navInstalled[] = $sliceNavItem($s);
            } elseif ($grp && $grp !== 'Vertical Slices') {
                $navDomains[$grp][] = $sliceNavItem($s);
            } else {
                $navUngrouped[] = $sliceNavItem($s);
            }
        }
        // Sort domains by lowest order of member slices
        uasort($navDomains, static function ($a, $b) {
            $minA = min(array_map(static fn ($i) => $i['order'] ?? 10, $a));
            $minB = min(array_map(static fn ($i) => $i['order'] ?? 10, $b));

            return $minA <=> $minB;
        });

        foreach ($navDomains as $groupName => $items) {
            $navMain[] = ['title' => $groupName, 'items' => self::withSections($items)];
        }
        $lifecycleItems = InstalledSliceNav::items(auth()->user());
        foreach ($lifecycleItems as $lItem) {
            $navInstalled[] = [
                'title' => $lItem['title'],
                'url' => $lItem['url'],
                'icon' => self::resolveLucide($lItem['icon'] ?? 'package'),
                'order' => 100,
                'section' => null,
                'installed' => true,
                'children' => [],
            ];
        }
        if ($installedGroup && ! empty($navInstalled)) {
            // Absent when nothing is installed — never an empty heading.
            $navMain[] = [
                'title' => (string) config('laraslice.nav.installed_group_label', 'Installed Slices'),
                'installed' => true,
                'items' => $navInstalled,
            ];
        }
        if (! empty($navUngrouped)) {
            $navMain[] = ['title' => 'Vertical Slices', 'items' => $navUngrouped];
        }
        // No Administration group in business mode: core/system
        // slices sit behind the Admin Mode switch ($navCore is
        // filed into the grouped system sidebar there).

        return [
            'slices' => $slices,
            'main' => $navMain,
            'activeGroup' => self::activeGroup($navMain),
            'mode' => $mode,
            'canAdminMode' => $canAdminMode,
        ];
    }

    /**
     * Mobile bottom-nav model, derived from the same grouped
     * structure the sidebar renders — never a hand-written
     * duplicate list (Phase A derived-surface rule). Primary
     * destinations are the first item of each group, capped;
     * the Installed Slices group is never the one squeezed
     * out (marketplace slices must stay reachable on mobile,
     * §7.20). Everything else rides in the overflow, grouped
     * as declared, so no destination is lost or duplicated
     * across the two surfaces.
     *
     * @param  array<int, array{title: string, items: array<int, array<string, mixed>>}>  $navMain
     * @return array{primary: array<int, array<string, mixed>>, overflow: array<int, array{title: string, items: array<int, array<string, mixed>>}>}
     */
    public static function mobileNav(array $navMain, int $maxPrimary = 4): array
    {
        $installedLabel = 'Installed Slices';
        try {
            $installedLabel = (string) config('laraslice.nav.installed_group_label', $installedLabel);
        } catch (\Throwable) {
            // No app bound (unit context): the default label stands.
        }

        $groups = [];
        foreach ($navMain as $group) {
            $items = array_values(array_filter(
                $group['items'] ?? [],
                static fn ($i) => empty($i['header']) && (string) ($i['url'] ?? '') !== ''
            ));
            if ($items !== []) {
                $title = (string) ($group['title'] ?? '');
                $isInstalledGroup = ($title === $installedLabel)
                    || ! empty($group['installed'])
                    || collect($items)->every(static fn ($i) => ! empty($i['installed']));
                $groups[] = [
                    'title' => $title,
                    'installed' => $isInstalledGroup,
                    'items' => $items,
                ];
            }
        }

        // Installed slices NEVER auto-join the bottom bar: they stay in
        // the overflow (More/sheet), keeping the bottom bar max 5 items
        // (up to $maxPrimary primary destinations + 1 More sheet trigger).
        $primary = [];
        $primaryUrls = [];
        foreach ($groups as $group) {
            if ($group['installed']) {
                continue;
            }
            if (count($primary) >= $maxPrimary) {
                break;
            }
            $item = $group['items'][0] + ['group' => $group['title']];
            $primary[] = $item;
            $primaryUrls[(string) $item['url']] = true;
        }

        $overflow = [];
        foreach ($groups as $group) {
            $items = array_values(array_filter(
                $group['items'],
                static fn ($i) => ! isset($primaryUrls[(string) $i['url']])
            ));
            if ($items !== []) {
                $overflow[] = ['title' => $group['title'], 'items' => $items];
            }
        }

        return ['primary' => $primary, 'overflow' => $overflow];
    }

    /**
     * The group that owns the current page: longest URL-prefix
     * match over item and child URLs (the same rule the
     * client-side active script applies to links). Workspace
     * never counts — it always ships in full.
     *
     * @param  array<int, array{title: string, items: array<int, array<string, mixed>>}>  $navMain
     */
    public static function activeGroup(array $navMain): ?string
    {
        $path = '/'.trim(request()->path(), '/');
        $best = null;
        $bestLen = -1;
        foreach ($navMain as $group) {
            $title = (string) ($group['title'] ?? '');
            if ($title === '' || $title === 'Workspace') {
                continue;
            }
            foreach ($group['items'] ?? [] as $item) {
                $urls = [(string) ($item['url'] ?? '')];
                foreach ($item['children'] ?? [] as $child) {
                    $urls[] = (string) ($child['url'] ?? '');
                }
                foreach ($urls as $url) {
                    $u = '/'.trim((string) parse_url($url, PHP_URL_PATH), '/');
                    if ($u === '' || $u === '/') {
                        continue;
                    }
                    $len = ($path === $u) ? strlen($u) + 10000
                        : ((str_starts_with($path.'/', $u.'/')) ? strlen($u) : -1);
                    if ($len > $bestLen) {
                        $bestLen = $len;
                        $best = $title;
                    }
                }
            }
        }

        return $best;
    }

    /**
     * Order one domain group's items the way the source
     * systems' workspace sidebars do (Stage E addendum):
     * unsectioned items first, then each declared section
     * as a header marker followed by its items. Sections
     * rank by their lowest member order; items inside a
     * section keep their declared order. A group with no
     * sections passes through untouched.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private static function withSections(array $items): array
    {
        $sections = [];
        foreach ($items as $item) {
            $section = $item['section'] ?? null;
            if (is_string($section) && $section !== '') {
                $sections[$section] = min($sections[$section] ?? PHP_INT_MAX, (int) ($item['order'] ?? 10));
            }
        }
        if ($sections === []) {
            return $items;
        }
        asort($sections);
        $rank = static fn (array $item) => ($item['section'] ?? null) ? (1000 + (array_search($item['section'], array_keys($sections), true) ?: 0)) : 0;
        usort($items, static fn ($a, $b) => [$rank($a), (int) ($a['order'] ?? 10)] <=> [$rank($b), (int) ($b['order'] ?? 10)]);

        $out = [];
        $current = null;
        foreach ($items as $item) {
            $section = $item['section'] ?? null;
            if ($section && $section !== $current) {
                $out[] = ['header' => $section, 'title' => $section, 'url' => '', 'icon' => '', 'children' => []];
                $current = $section;
            }
            $out[] = $item;
        }

        return $out;
    }

    /**
     * Palette entries for the lazy command-palette index.
     *
     * @return array<int, array{title: string, url: string, icon: string}>
     */
    public static function paletteItems(): array
    {
        $items = [];
        foreach (self::dedupeSlices(LaraSlice::getNavigableSlices(true)) as $s) {
            $items[] = [
                'title' => (string) ($s['label'] ?? $s['title'] ?? $s['name'] ?? 'Slice'),
                'url' => (string) ($s['url'] ?? ''),
                'icon' => self::resolveLucide($s['icon'] ?? 'box'),
            ];
        }

        return $items;
    }

    /**
     * Resolve a declared icon name to a Lucide component name,
     * with the legacy alias map the layout used to carry.
     */
    public static function resolveLucide($iconName): string
    {
        static $factory = null;
        if ($factory === null) {
            $factory = app(Factory::class);
        }
        $map = [
            'basket' => 'shopping-bag',
            'shop' => 'shopping-bag',
            'cart' => 'shopping-cart',
            'bag' => 'shopping-bag',
            'box' => 'box',
            'cube' => 'box',
            'cube-2' => 'boxes',
            'cube-3' => 'box',
            'people' => 'users',
            'user' => 'user',
            'security-user' => 'shield-check',
            'shield' => 'shield',
            'shield-check' => 'shield-check',
            'lock' => 'lock',
            'key' => 'key',
            'setting-2' => 'settings',
            'settings' => 'settings',
            'document' => 'file-text',
            'file' => 'file-text',
            'chart-pie-simple' => 'pie-chart',
            'chart' => 'bar-chart-3',
            'element-11' => 'layout-dashboard',
            'dashboard' => 'layout-dashboard',
            'wallet' => 'wallet',
            'notification-status' => 'bell',
            'bell' => 'bell',
            'message-text-2' => 'message-square',
            'chat' => 'message-square',
            'wand' => 'wand-2',
            'code' => 'code',
            'database' => 'database',
            'tag' => 'tag',
            'layers' => 'layers',
            'package' => 'package',
        ];
        $clean = strtolower(trim((string) $iconName));
        $target = $map[$clean] ?? (str_starts_with($clean, 'lucide-') ? substr($clean, 7) : ($clean ?: 'box'));
        try {
            $factory->svg('lucide-'.$target);

            return $target;
        } catch (\Throwable $e) {
            return 'box';
        }
    }
}
