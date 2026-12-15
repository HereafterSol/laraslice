<?php

declare(strict_types=1);

namespace LaraSlice\Core\Lifecycle;

use DomainException;

/**
 * Phase A slice-package lifecycle state machine (LIFECYCLE-CONTRACT.md / lifecycle.json).
 *
 * 8 states: planned, applying, verified, active, failed, disabled, uninstalling, removed.
 * ONLY `active` is live/visible. Transitions not listed in lifecycle.json are refused.
 */
final class SliceLifecycleMachine
{
    public const STATE_PLANNED = 'planned';

    public const STATE_APPLYING = 'applying';

    public const STATE_VERIFIED = 'verified';

    public const STATE_ACTIVE = 'active';

    public const STATE_FAILED = 'failed';

    public const STATE_DISABLED = 'disabled';

    public const STATE_UNINSTALLING = 'uninstalling';

    public const STATE_REMOVED = 'removed';

    /** @var array<string, array{live: bool, terminal: bool}> */
    public const STATES = [
        self::STATE_PLANNED => ['live' => false, 'terminal' => false],
        self::STATE_APPLYING => ['live' => false, 'terminal' => false],
        self::STATE_VERIFIED => ['live' => false, 'terminal' => false],
        self::STATE_ACTIVE => ['live' => true, 'terminal' => false],
        self::STATE_FAILED => ['live' => false, 'terminal' => false],
        self::STATE_DISABLED => ['live' => false, 'terminal' => false],
        self::STATE_UNINSTALLING => ['live' => false, 'terminal' => false],
        self::STATE_REMOVED => ['live' => false, 'terminal' => true],
    ];

    /** @var list<string> */
    public const LIVE_STATES = [self::STATE_ACTIVE];

    /**
     * Exact transition table from lifecycle.json (`from => [to, ...]`).
     *
     * @var array<string, list<string>>
     */
    public const TRANSITIONS = [
        self::STATE_PLANNED => [
            self::STATE_APPLYING,
            self::STATE_FAILED,
            self::STATE_DISABLED,
            self::STATE_UNINSTALLING,
            self::STATE_VERIFIED,
        ],
        self::STATE_APPLYING => [
            self::STATE_VERIFIED,
            self::STATE_FAILED,
        ],
        self::STATE_VERIFIED => [
            self::STATE_ACTIVE,
            self::STATE_DISABLED,
            self::STATE_FAILED,
        ],
        self::STATE_ACTIVE => [
            self::STATE_PLANNED,
            self::STATE_DISABLED,
            self::STATE_UNINSTALLING,
        ],
        self::STATE_DISABLED => [
            self::STATE_ACTIVE,
            self::STATE_PLANNED,
            self::STATE_UNINSTALLING,
            self::STATE_FAILED,
        ],
        self::STATE_FAILED => [
            self::STATE_PLANNED,
            self::STATE_ACTIVE,
            self::STATE_DISABLED,
            self::STATE_REMOVED,
        ],
        self::STATE_UNINSTALLING => [
            self::STATE_REMOVED,
            self::STATE_FAILED,
        ],
        self::STATE_REMOVED => [
            self::STATE_PLANNED,
        ],
    ];

    public static function isValidState(string $state): bool
    {
        return isset(self::STATES[$state]);
    }

    public static function isLive(string $state): bool
    {
        return (self::STATES[$state]['live'] ?? false) === true;
    }

    public static function canTransition(string $from, string $to): bool
    {
        if (! self::isValidState($from) || ! self::isValidState($to)) {
            return false;
        }
        if ($from === $to) {
            return true;
        }

        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    public static function assertTransition(string $from, string $to): void
    {
        if (! self::canTransition($from, $to)) {
            throw new DomainException("Lifecycle transition '{$from}' -> '{$to}' is not permitted by the contract.");
        }
    }

    /**
     * Normalize a package/slice identifier (e.g. "acme/attendance-plus") into a safe URL/directory slug.
     */
    public static function slugFor(string $name): string
    {
        $leaf = str_contains($name, '/') ? substr($name, strrpos($name, '/') + 1) : $name;
        $slug = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9._-]+/', '-', $leaf), '-'));

        return $slug !== '' ? $slug : 'slice';
    }

    public static function labelFor(string $name, array $declaration = []): string
    {
        $explicit = $declaration['title'] ?? $declaration['label'] ?? $declaration['slice'] ?? null;
        if (is_string($explicit) && trim($explicit) !== '') {
            return trim($explicit);
        }
        $slug = self::slugFor($name);

        return ucwords(str_replace(['-', '_', '.'], ' ', $slug));
    }
}
