<?php

declare(strict_types=1);

namespace LaraSlice\Support;

use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\ApiTokens\Services\ApiTokensGate;
use LaraSlice\Slices\DataImport\Services\DataImportGate;
use LaraSlice\Slices\FileMedia\Services\MediaGate;
use LaraSlice\Slices\Notifications\Services\NotificationsGate;
use LaraSlice\Slices\Party\Services\PartyGate;
use LaraSlice\Slices\QueuesJobs\Services\QueuesGate;
use LaraSlice\Slices\Webhooks\Services\WebhooksGate;

/**
 * Derived Admin Mode contributions for the 13 core slices.
 *
 * One registry is the single source for the system sidebar:
 * every core slice declares its Admin group, label and route
 * here, and its live state is derived — never hand-written in
 * a host layout:
 *
 *  - linked:    the slice's route is registered; the nav item
 *               points at the real, action-wired core surface.
 *  - gated_off: the slice ships inert behind its gate; the nav
 *               item renders disabled with the named reason
 *               and a Settings toggle link instead of a dead
 *               URL. Enabling the toggle in Settings registers
 *               the routes on the next request.
 *
 * A host that provides its own surface for a slice (e.g. a
 * tenant-scoped principal registry instead of the core Users
 * directory) overrides that one contribution through config
 * `laraslice.admin.contributions.{Slice}.url` — and should
 * switch the duplicate core surface off (see
 * `laraslice.users.web_ui_enabled`) so no parallel dead
 * surface remains.
 */
final class AdminContributions
{
    /**
     * slice => [group, label, route, gate|null, scoped]
     *
     * gate: [gate class, env key, settings key, settings section id, reason]
     * scoped: visible to a scoped tenant admin (admin.mode
     * permission, not a platform grant) — People & Access only,
     * and only the surfaces a school admin already operates.
     *
     * @var array<string, array{group: string, label: string, route: string, gate: ?array{class: string, env: string, setting: string, section: string, reason: string}, scoped: bool}>
     */
    private const REGISTRY = [
        'Users' => ['group' => 'People & Access', 'label' => 'Users', 'route' => 'users.index', 'gate' => null, 'scoped' => true],
        'Roles' => ['group' => 'People & Access', 'label' => 'Roles & Permissions', 'route' => 'roles.index', 'gate' => null, 'scoped' => true],
        'Auth' => ['group' => 'People & Access', 'label' => 'Authentication & MFA', 'route' => 'users.mfa', 'gate' => null, 'scoped' => false],
        'Party' => ['group' => 'People & Access', 'label' => 'Parties', 'route' => 'parties.index', 'gate' => [
            'class' => PartyGate::class,
            'env' => 'LARASLICE_PARTY_ENABLED',
            'setting' => 'party.enabled',
            'section' => 'Party:party',
            'reason' => 'Party domain is inert until activated — identity behaviour does not attach to Users while off.',
        ], 'scoped' => false],
        'Settings' => ['group' => 'System', 'label' => 'Platform settings', 'route' => 'settings.hub', 'gate' => null, 'scoped' => false],
        'Workflows' => ['group' => 'System', 'label' => 'Workflows', 'route' => 'workflows.index', 'gate' => null, 'scoped' => false],
        'Audit' => ['group' => 'System', 'label' => 'Audit log', 'route' => 'audit.index', 'gate' => null, 'scoped' => false],
        'ApiTokens' => ['group' => 'System', 'label' => 'API Tokens', 'route' => 'apitokens.index', 'gate' => [
            'class' => ApiTokensGate::class,
            'env' => 'LARASLICE_API_TOKENS_ENABLED',
            'setting' => 'apitokens.enabled',
            'section' => 'ApiTokens:apitokens',
            'reason' => 'Token management surface ships inert; issued tokens keep authenticating while off.',
        ], 'scoped' => false],
        'Webhooks' => ['group' => 'System', 'label' => 'Webhooks', 'route' => 'webhooks.index', 'gate' => [
            'class' => WebhooksGate::class,
            'env' => 'LARASLICE_WEBHOOKS_ENABLED',
            'setting' => 'webhooks.enabled',
            'section' => 'Webhooks:webhooks',
            'reason' => 'Outbound webhook endpoints and deliveries ship inert; dispatch is a no-op while off.',
        ], 'scoped' => false],
        'Notifications' => ['group' => 'System', 'label' => 'Notifications', 'route' => 'notifications.index', 'gate' => [
            'class' => NotificationsGate::class,
            'env' => 'LARASLICE_NOTIFICATIONS_ENABLED',
            'setting' => 'notifications.enabled',
            'section' => 'Notifications:notifications',
            'reason' => 'Notification inbox and preferences ship inert; programmatic dispatch still works while off.',
        ], 'scoped' => false],
        'QueuesJobs' => ['group' => 'System', 'label' => 'Queues & Jobs', 'route' => 'queues.index', 'gate' => [
            'class' => QueuesGate::class,
            'env' => 'LARASLICE_QUEUES_ENABLED',
            'setting' => 'queues.enabled',
            'section' => 'QueuesJobs:queues',
            'reason' => 'Queue governance surface ships inert; Laravel queues themselves keep running while off.',
        ], 'scoped' => false],
        'DataImport' => ['group' => 'Data', 'label' => 'Data Import', 'route' => 'dataimport.index', 'gate' => [
            'class' => DataImportGate::class,
            'env' => 'LARASLICE_DATAIMPORT_ENABLED',
            'setting' => 'dataimport.enabled',
            'section' => 'DataImport:dataimport',
            'reason' => 'Tabular import surface ships inert; import definitions stay declared data while off.',
        ], 'scoped' => false],
        'FileMedia' => ['group' => 'Data', 'label' => 'Media', 'route' => 'media.index', 'gate' => [
            'class' => MediaGate::class,
            'env' => 'LARASLICE_MEDIA_ENABLED',
            'setting' => 'media.enabled',
            'section' => 'FileMedia:media',
            'reason' => 'Media library surface ships inert; programmatic media storage still works while off.',
        ], 'scoped' => false],
    ];

    /** @return array<int, string> the 13 core slice names, registry order */
    public static function slices(): array
    {
        return array_keys(self::REGISTRY);
    }

    public static function isCoreSlice(string $name): bool
    {
        return isset(self::REGISTRY[$name]);
    }

    public static function groupFor(string $name): ?string
    {
        return self::REGISTRY[$name]['group'] ?? null;
    }

    /**
     * Every core slice's contribution with its derived state.
     *
     * @return array<int, array{slice: string, group: string, label: string, state: string, url: ?string, route: string, scoped: bool, gate: ?array{env: string, setting: string, section: string, reason: string, enabled: bool}}>
     */
    public static function all(): array
    {
        $out = [];
        foreach (self::REGISTRY as $slice => $def) {
            $gate = null;
            $gateOn = true;
            if ($def['gate'] !== null) {
                $gateOn = $def['gate']['class']::enabled();
                $gate = [
                    'env' => $def['gate']['env'],
                    'setting' => $def['gate']['setting'],
                    'section' => $def['gate']['section'],
                    'reason' => $def['gate']['reason'],
                    'enabled' => $gateOn,
                ];
            }

            $overrideUrl = config("laraslice.admin.contributions.{$slice}.url");
            $routeExists = Route::has($def['route']);
            // Party is the one slice whose routes register while
            // its domain gate is off: it stays linked, flagged
            // inactive, so the surface is reachable and the
            // activation toggle is discoverable from Settings.
            $linked = $overrideUrl !== null && $overrideUrl !== ''
                || $routeExists;

            $out[] = [
                'slice' => $slice,
                'group' => $def['group'],
                'label' => (string) (config("laraslice.admin.contributions.{$slice}.label") ?: $def['label']),
                'state' => $linked ? ($gateOn ? 'linked' : 'linked_inactive') : 'gated_off',
                'url' => $linked
                    ? (string) ($overrideUrl ?: route($def['route']))
                    : null,
                'route' => $def['route'],
                'scoped' => $def['scoped'],
                'gate' => $gate,
            ];
        }

        return $out;
    }

    /**
     * Grouped contributions for the Admin sidebar. Scoped
     * tenant admins (no platform grant) receive only their
     * scoped People & Access surfaces.
     *
     * @return array<int, array{title: string, items: array<int, array<string, mixed>>}>
     */
    public static function groups(mixed $user): array
    {
        $full = AdminMode::isFullAdmin($user);
        $grouped = [];
        foreach (self::all() as $item) {
            if (! $full && ! $item['scoped']) {
                continue;
            }
            $grouped[$item['group']][] = $item;
        }

        $out = [];
        foreach (['People & Access', 'System', 'Data'] as $group) {
            if (! empty($grouped[$group])) {
                $out[] = ['title' => $group, 'items' => $grouped[$group]];
            }
        }

        return $out;
    }

    /** Settings-hub URL carrying the toggle for a gated slice. */
    public static function toggleUrl(array $item): ?string
    {
        if (empty($item['gate']['section']) || ! Route::has('settings.hub')) {
            return null;
        }

        return route('settings.hub', ['section' => $item['gate']['section']]);
    }
}
