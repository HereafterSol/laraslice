<?php

declare(strict_types=1);

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\Core\Audit\AuditChain;
use LaraSlice\Core\Discovery\ManifestRepository;
use LaraSlice\Core\Discovery\SliceManager;
use LaraSlice\Core\Governance\PolicyAsCode;
use LaraSlice\Support\SystemDrift;
use LaraSlice\Support\SystemMind;

/**
 * One standard verification command shipped with generated LaraSlice projects
 * (Adopt item + `slice:make` completion).
 *
 * Runs declaration integrity, Mind <-> Heart drift, registry/route integrity,
 * audit hash-chain check, and policy-as-code checks in one invocation.
 */
final class SliceVerifyCommand extends Command
{
    use JsonOutput;

    protected $signature = 'slice:verify
                            {--slice= : Verify a single slice by name or handle}
                            {--strict : Fail on warnings as well as errors}
                            {--format=text : Output format: text or json} {--json : Emit one JSON object instead of text}';

    protected $description = 'Run the standard project verification checks (manifests, drift, routes/claims, audit chain, policy-as-code).';

    public function handle(SliceManager $manager): int
    {
        $this->beginJson();
        $manager->discover(true);

        $targetSlice = $this->option('slice') ? strtolower((string) $this->option('slice')) : null;
        $strict = (bool) $this->option('strict');
        $checks = [];
        $errors = 0;
        $warnings = 0;

        // 1. Declaration YAML validity
        $manifestIssues = [];
        foreach ($manager->discoveredSlices() as $slice) {
            if ($targetSlice !== null && strtolower($slice->name) !== $targetSlice && strtolower((string) ($slice->raw['handle'] ?? '')) !== $targetSlice) {
                continue;
            }
            try {
                if (is_file($slice->path.'/slice.yaml') || is_file($slice->path.'/slice.yml')) {
                    ManifestRepository::readFromSliceDir($slice->path);
                }
            } catch (\Throwable $e) {
                $manifestIssues[] = $slice->name.': '.$e->getMessage();
            }
        }
        $checks['manifests'] = [
            'ok' => $manifestIssues === [],
            'issues' => $manifestIssues,
        ];
        if ($manifestIssues !== []) {
            $errors += count($manifestIssues);
        }

        // 2. Registry collisions
        $collisions = $manager->nameCollisions();
        $checks['registry_collisions'] = [
            'ok' => $collisions === [],
            'issues' => array_map(fn ($c) => is_array($c) ? (string) ($c['name'] ?? json_encode($c)) : (string) $c, $collisions),
        ];
        if ($collisions !== []) {
            $warnings += count($collisions);
        }

        // 3. Mind <-> Heart drift (when system.yaml exists)
        $mind = SystemMind::load();
        if (is_array($mind)) {
            $driftFindings = SystemDrift::audit($mind, [], []);
            $driftErrors = array_values(array_filter($driftFindings, fn ($f) => ($f['severity'] ?? '') === 'error'));
            $driftWarns = array_values(array_filter($driftFindings, fn ($f) => ($f['severity'] ?? '') === 'warning'));
            $checks['drift'] = [
                'ok' => $driftErrors === [],
                'errors' => count($driftErrors),
                'warnings' => count($driftWarns),
            ];
            $errors += count($driftErrors);
            $warnings += count($driftWarns);
        } else {
            $checks['drift'] = ['ok' => true, 'skipped' => true, 'reason' => 'No porting/system.yaml present.'];
        }

        // 4. Audit hash-chain integrity
        if (Schema::hasTable('laraslice_audit_logs')) {
            $chain = AuditChain::verify();
            $checks['audit_chain'] = $chain;
            if (! ($chain['ok'] ?? false)) {
                $errors++;
            }
        } else {
            $checks['audit_chain'] = ['ok' => true, 'skipped' => true, 'reason' => 'laraslice_audit_logs table not migrated yet.'];
        }

        // 5. Policy-as-code & marketplace closure
        $policy = PolicyAsCode::load();
        $policyOk = ($policy['controls']['allow_marketplace'] ?? false) === false
            && ($policy['controls']['studio_promote_enabled'] ?? false) === false;
        $checks['governance_policy'] = [
            'ok' => $policyOk,
            'marketplace_closed' => ($policy['controls']['allow_marketplace'] ?? false) === false,
            'studio_promote_disabled' => ($policy['controls']['studio_promote_enabled'] ?? false) === false,
        ];
        if (! $policyOk) {
            $errors++;
        }

        $passed = $errors === 0 && (! $strict || $warnings === 0);
        $summary = [
            'spec' => 'laraslice/verify/v1',
            'success' => $passed,
            'errors' => $errors,
            'warnings' => $warnings,
            'strict' => $strict,
            'checks' => $checks,
        ];

        if ($this->wantsJson()) {
            return $this->emitJson($summary, $passed ? self::SUCCESS : self::FAILURE);
        }

        foreach ($checks as $name => $result) {
            $ok = $result['ok'] ?? true;
            $status = ! empty($result['skipped']) ? 'SKIP' : ($ok ? 'PASS' : 'FAIL');
            $this->line(sprintf('[%s] %s', $status, $name));
        }

        if (! $passed) {
            $this->error("Verification failed with {$errors} error(s) and {$warnings} warning(s).");

            return self::FAILURE;
        }

        $this->info('All slice:verify checks passed.');

        return self::SUCCESS;
    }
}
