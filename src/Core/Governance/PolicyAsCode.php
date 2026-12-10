<?php

declare(strict_types=1);

namespace LaraSlice\Core\Governance;

use Illuminate\Support\Facades\File;
use Symfony\Component\Yaml\Yaml;

/**
 * Policy-as-code enforcer (Phase 2 Item 7).
 *
 * Loads protected Studio controls from a committed repository policy file
 * (default: `policy/studio-policy.yaml`) guarded via CODEOWNERS. Runtime
 * Studio configuration edits CANNOT weaken any protected baseline control
 * (MFA floor, audit chain, closed marketplace D18, no-promote D15, PR
 * approval minimum, fail-closed tenancy).
 */
final class PolicyAsCode
{
    /** Ordered strictness rank for MFA modes (higher = stronger). */
    private const MFA_STRICTNESS = [
        'off' => 0,
        'optional' => 1,
        'privileged_only' => 2,
        'all' => 3,
    ];

    public static function defaultPolicyPath(?string $basePath = null): string
    {
        $configured = config('laraslice.governance.policy_path');
        if (is_string($configured) && trim($configured) !== '') {
            return $configured;
        }

        $root = $basePath ?? self::projectRoot();
        $candidate = rtrim($root, '/\\').'/policy/studio-policy.yaml';
        if (is_file($candidate)) {
            return $candidate;
        }

        return dirname(__DIR__, 3).'/policy/studio-policy.yaml';
    }

    public static function projectRoot(): string
    {
        if (function_exists('base_path')) {
            try {
                $path = base_path();
                if (is_string($path) && is_file($path.'/policy/studio-policy.yaml')) {
                    return $path;
                }
            } catch (\Throwable) {
            }
        }

        return dirname(__DIR__, 3);
    }

    /** @return array<string, mixed> */
    public static function load(?string $policyPath = null): array
    {
        $path = $policyPath ?? self::defaultPolicyPath();
        $baseline = self::defaults();

        if (! is_file($path)) {
            return $baseline;
        }

        $parsed = Yaml::parseFile($path);
        if (! is_array($parsed)) {
            return $baseline;
        }

        $controls = array_replace_recursive($baseline['controls'], (array) ($parsed['controls'] ?? []));
        $protectedPaths = array_values(array_unique(array_merge(
            $baseline['protected_paths'],
            array_map('strval', (array) ($parsed['protected_paths'] ?? []))
        )));

        return [
            'version' => (int) ($parsed['version'] ?? $baseline['version']),
            'policy_path' => $path,
            'policy_hash' => hash_file('sha256', $path) ?: hash('sha256', (string) File::get($path)),
            'codeowners_required' => (bool) ($parsed['codeowners_required'] ?? $baseline['codeowners_required']),
            'controls' => $controls,
            'protected_paths' => $protectedPaths,
        ];
    }

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'version' => 1,
            'policy_path' => null,
            'policy_hash' => null,
            'codeowners_required' => true,
            'controls' => [
                'mfa_enforcement' => 'privileged_only',
                'audit_chain_required' => true,
                'allow_marketplace' => false,
                'studio_promote_enabled' => false,
                'min_pr_approvals' => 1,
                'require_status_checks' => true,
                'fail_closed_tenancy' => true,
                'studio_enforced' => true,
            ],
            'protected_paths' => [
                'policy/studio-policy.yaml',
                '.github/CODEOWNERS',
                'schemas/',
                'conformance/',
                'src/Core/Security/',
                'src/Core/Governance/',
            ],
        ];
    }

    /**
     * Assert that a proposed runtime override does NOT weaken any protected control.
     *
     * @param  array<string, mixed>  $proposedOverrides
     *
     * @throws PolicyViolationException
     */
    public static function assertRuntimeOverridesAllowed(array $proposedOverrides, ?string $policyPath = null): void
    {
        $policy = self::load($policyPath);
        $controls = $policy['controls'];

        if (array_key_exists('mfa_enforcement', $proposedOverrides)) {
            $floor = strtolower((string) ($controls['mfa_enforcement'] ?? 'privileged_only'));
            $next = strtolower((string) $proposedOverrides['mfa_enforcement']);
            $floorRank = self::MFA_STRICTNESS[$floor] ?? 2;
            $nextRank = self::MFA_STRICTNESS[$next] ?? -1;
            if ($nextRank < $floorRank) {
                throw new PolicyViolationException(
                    'mfa_enforcement',
                    "Runtime override '{$next}' cannot weaken policy-as-code MFA floor '{$floor}'. Modify policy/studio-policy.yaml via reviewed commit."
                );
            }
        }

        if (array_key_exists('allow_marketplace', $proposedOverrides) && (bool) $proposedOverrides['allow_marketplace'] === true && ($controls['allow_marketplace'] ?? false) === false) {
            throw new PolicyViolationException(
                'allow_marketplace',
                'Marketplace remains CLOSED (D18); runtime setting cannot enable it.'
            );
        }

        if (array_key_exists('studio_promote_enabled', $proposedOverrides) && (bool) $proposedOverrides['studio_promote_enabled'] === true && ($controls['studio_promote_enabled'] ?? false) === false) {
            throw new PolicyViolationException(
                'studio_promote_enabled',
                'Studio NEVER promotes (D15); runtime setting cannot enable promotion.'
            );
        }

        if (array_key_exists('min_pr_approvals', $proposedOverrides)) {
            $floor = (int) ($controls['min_pr_approvals'] ?? 1);
            $next = (int) $proposedOverrides['min_pr_approvals'];
            if ($next < $floor) {
                throw new PolicyViolationException(
                    'min_pr_approvals',
                    "Runtime override min_pr_approvals={$next} cannot go below committed policy floor ({$floor})."
                );
            }
        }

        foreach (['audit_chain_required', 'require_status_checks', 'fail_closed_tenancy', 'studio_enforced'] as $boolFloor) {
            if (array_key_exists($boolFloor, $proposedOverrides) && ($controls[$boolFloor] ?? true) === true && ! filter_var($proposedOverrides[$boolFloor], FILTER_VALIDATE_BOOLEAN)) {
                throw new PolicyViolationException(
                    $boolFloor,
                    "Control '{$boolFloor}' is locked true in policy-as-code and cannot be disabled at runtime."
                );
            }
        }
    }

    /**
     * Check CODEOWNERS presence & coverage for protected policy paths.
     *
     * @return array{ok: bool, file: ?string, missing_paths: list<string>}
     */
    public static function verifyCodeowners(?string $root = null, ?string $policyPath = null): array
    {
        $root ??= self::projectRoot();
        $policy = self::load($policyPath ?? ($root.'/policy/studio-policy.yaml'));
        $candidates = [
            $root.'/.github/CODEOWNERS',
            $root.'/CODEOWNERS',
            $root.'/docs/CODEOWNERS',
        ];
        $file = null;
        foreach ($candidates as $cand) {
            if (is_file($cand)) {
                $file = $cand;
                break;
            }
        }
        if ($file === null) {
            return ['ok' => false, 'file' => null, 'missing_paths' => $policy['protected_paths']];
        }

        $lines = preg_split('/\R/', (string) file_get_contents($file)) ?: [];
        $patterns = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $parts = preg_split('/\s+/', $trimmed);
            if (is_array($parts) && count($parts) >= 2) {
                $patterns[] = ltrim($parts[0], '/');
            }
        }

        $missing = [];
        foreach ($policy['protected_paths'] as $path) {
            $clean = ltrim((string) $path, '/');
            $covered = false;
            foreach ($patterns as $pattern) {
                if ($pattern === '*' || $pattern === $clean || str_starts_with($clean, rtrim($pattern, '*'))) {
                    $covered = true;
                    break;
                }
            }
            if (! $covered) {
                $missing[] = $clean;
            }
        }

        return [
            'ok' => $missing === [],
            'file' => $file,
            'missing_paths' => $missing,
        ];
    }
}
