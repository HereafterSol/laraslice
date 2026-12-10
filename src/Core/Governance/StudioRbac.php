<?php

declare(strict_types=1);

namespace LaraSlice\Core\Governance;

/**
 * Complete Team-Mode RBAC Matrix for LaraSlice Studio (Phase 2 Item 7).
 *
 * Seven distinct roles covering planning, design, build, approval, operations,
 * security administration, and independent audit.
 *
 * Binding Decision D15: Studio NEVER promotes. Neither `studio.promote` nor
 * `studio.deploy` may appear in any role grant.
 */
final class StudioRbac
{
    public const ROLE_VIEWER = 'viewer';

    public const ROLE_DESIGNER = 'designer';

    public const ROLE_BUILDER = 'builder';

    public const ROLE_APPROVER = 'approver';

    public const ROLE_OPERATOR = 'operator';

    public const ROLE_SEC_ADMIN = 'sec-admin';

    public const ROLE_AUDITOR = 'auditor';

    /** Capabilities permanently barred from Studio (D15). */
    public const FORBIDDEN_ABILITIES = [
        'studio.promote',
        'studio.deploy',
        'studio.marketplace.open',
    ];

    /** @var array<string, list<string>> */
    public const MATRIX = [
        self::ROLE_VIEWER => [
            'studio.access',
            'studio.policy.view',
            'studio.drift.view',
        ],
        self::ROLE_DESIGNER => [
            'studio.access',
            'studio.design',
            'studio.blueprint',
            'studio.plan.edit',
            'studio.create',
            'studio.policy.view',
            'studio.drift.view',
        ],
        self::ROLE_BUILDER => [
            'studio.access',
            'studio.design',
            'studio.create',
            'studio.blueprint',
            'studio.plan.edit',
            'studio.migrate',
            'studio.policy.view',
            'studio.drift.view',
        ],
        self::ROLE_APPROVER => [
            'studio.access',
            'studio.blueprint',
            'studio.plan.approve',
            'studio.policy.view',
            'studio.drift.view',
            'studio.audit.view',
        ],
        self::ROLE_OPERATOR => [
            'studio.access',
            'studio.operate',
            'studio.backup',
            'studio.migrate',
            'studio.policy.view',
            'studio.drift.view',
        ],
        self::ROLE_SEC_ADMIN => [
            'studio.access',
            'studio.security.manage',
            'studio.policy.view',
            'studio.audit.view',
            'studio.wipe',
            'studio.restore',
            'studio.drift.view',
        ],
        self::ROLE_AUDITOR => [
            'studio.access',
            'studio.audit.view',
            'studio.policy.view',
            'studio.drift.view',
            'studio.operate.view',
        ],
    ];

    /** @var array<string, string> */
    private const ALIASES = [
        'viewer' => self::ROLE_VIEWER,
        'designer' => self::ROLE_DESIGNER,
        'builder' => self::ROLE_BUILDER,
        'developer' => self::ROLE_BUILDER,
        'approver' => self::ROLE_APPROVER,
        'operator' => self::ROLE_OPERATOR,
        'secadmin' => self::ROLE_SEC_ADMIN,
        'sec-admin' => self::ROLE_SEC_ADMIN,
        'sec_admin' => self::ROLE_SEC_ADMIN,
        'security-admin' => self::ROLE_SEC_ADMIN,
        'it-security' => self::ROLE_SEC_ADMIN,
        'auditor' => self::ROLE_AUDITOR,
    ];

    public static function normalizeRole(string $slug): string
    {
        $key = strtolower(trim($slug));

        return self::ALIASES[$key] ?? $key;
    }

    /** @return list<string> */
    public static function roles(): array
    {
        return array_keys(self::MATRIX);
    }

    /** @return array<string, list<string>> */
    public static function matrix(): array
    {
        return self::MATRIX;
    }

    /** @return list<string> */
    public static function permissionsForRole(string $roleSlug): array
    {
        $canonical = self::normalizeRole($roleSlug);
        $configured = config("laraslice.studio.rbac.matrix.{$canonical}");
        if (is_array($configured)) {
            return array_values(array_diff(array_map('strval', $configured), self::FORBIDDEN_ABILITIES));
        }

        return self::MATRIX[$canonical] ?? [];
    }

    /** Check whether a role slug grants a Studio ability (D15 abilities always false). */
    public static function roleAllows(string $roleSlug, string $ability): bool
    {
        if (in_array($ability, self::FORBIDDEN_ABILITIES, true)) {
            return false;
        }

        $granted = self::permissionsForRole($roleSlug);

        return in_array($ability, $granted, true);
    }

    /** Map legacy Studio abilities onto team RBAC ability groups cleanly. */
    public static function legacyAbilityMatches(string $roleSlug, string $ability): bool
    {
        if (self::roleAllows($roleSlug, $ability)) {
            return true;
        }

        // Compatibility bridges: legacy route middleware checks `studio.blueprint` for design/plan
        if ($ability === 'studio.blueprint' && self::roleAllows($roleSlug, 'studio.design')) {
            return true;
        }

        return false;
    }
}
