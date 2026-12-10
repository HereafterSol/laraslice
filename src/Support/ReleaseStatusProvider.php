<?php

declare(strict_types=1);

namespace LaraSlice\Support;

use LaraSlice\Core\Governance\PolicyAsCode;

/**
 * Read-Only PR Approvals, Required Checks & Pipeline Status Provider (D15).
 *
 * Studio NEVER promotes, merges, or deploys. This service only surfaces
 * reviewed PR approval counts, CI check verdicts, and pipeline status from
 * configured CI feeds or declarative snapshot files alongside PolicyAsCode floors.
 */
final class ReleaseStatusProvider
{
    /**
     * Collect read-only promotion/PR readiness data (zero write actions, D15).
     *
     * @return array<string, mixed>
     */
    public static function collect(?string $statusFilePath = null): array
    {
        $policy = PolicyAsCode::load();
        $minApprovals = (int) ($policy['controls']['min_pr_approvals'] ?? 1);
        $requireChecks = (bool) ($policy['controls']['require_status_checks'] ?? true);

        $path = $statusFilePath ?? self::defaultStatusPath();
        $raw = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        if (! is_array($raw)) {
            return [
                'read_only' => true,
                'promotion_allowed_in_studio' => false,
                'promotion_mechanism' => 'git_and_ci_only',
                'configured' => false,
                'policy_floor' => [
                    'min_pr_approvals' => $minApprovals,
                    'require_status_checks' => $requireChecks,
                ],
                'pr' => null,
                'checks' => [],
                'pipeline' => [
                    'status' => 'unconfigured',
                    'summary' => 'No CI status feed file found; configure laraslice.studio.ci_status_path or CI artifact.',
                ],
                'ready_for_ci_merge' => false,
            ];
        }

        $pr = is_array($raw['pr'] ?? null) ? $raw['pr'] : [];
        $approvals = (int) ($pr['approvals'] ?? 0);
        $checks = is_array($raw['checks'] ?? null) ? array_values($raw['checks']) : [];
        $pipeline = is_array($raw['pipeline'] ?? null) ? $raw['pipeline'] : ['status' => 'unknown'];

        $allChecksPassed = true;
        foreach ($checks as $check) {
            if (! is_array($check)) {
                continue;
            }
            $required = (bool) ($check['required'] ?? true);
            $conclusion = strtolower((string) ($check['status'] ?? $check['conclusion'] ?? 'pending'));
            if ($required && ! in_array($conclusion, ['passed', 'success', 'neutral', 'skipped'], true)) {
                $allChecksPassed = false;
            }
        }
        if ($requireChecks && $checks === []) {
            $allChecksPassed = false;
        }

        $pipelineOk = in_array(strtolower((string) ($pipeline['status'] ?? '')), ['passed', 'success', 'green'], true);
        $approvalsOk = $approvals >= $minApprovals;

        return [
            'read_only' => true,
            'promotion_allowed_in_studio' => false,
            'promotion_mechanism' => 'git_and_ci_only',
            'configured' => true,
            'policy_floor' => [
                'min_pr_approvals' => $minApprovals,
                'require_status_checks' => $requireChecks,
            ],
            'pr' => [
                'number' => $pr['number'] ?? null,
                'title' => (string) ($pr['title'] ?? ''),
                'branch' => (string) ($pr['branch'] ?? ''),
                'base_branch' => (string) ($pr['base_branch'] ?? 'main'),
                'approvals' => $approvals,
                'required_approvals' => $minApprovals,
                'reviewers' => (array) ($pr['reviewers'] ?? []),
                'approvals_met' => $approvalsOk,
            ],
            'checks' => $checks,
            'checks_met' => $allChecksPassed,
            'pipeline' => $pipeline,
            'ready_for_ci_merge' => $approvalsOk && $allChecksPassed && $pipelineOk,
        ];
    }

    public static function defaultStatusPath(): string
    {
        $configured = config('laraslice.studio.ci_status_path');
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        if (function_exists('storage_path')) {
            $storageFile = storage_path('app/laraslice/ci-status.json');
            if (is_file($storageFile)) {
                return $storageFile;
            }
        }

        return dirname(__DIR__, 2).'/conformance/ci-status.json';
    }
}
