<?php

declare(strict_types=1);

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\Support\DeployManager;
use LaraSlice\Support\LocalDirDeployTransport;
use LaraSlice\Support\ServerDeployManager;
use LaraSlice\Support\SshDeployTransport;

/**
 * slice:deploy (Round 2 WS4; server target Round 3 Item 4).
 *
 * Safe by default: without --yes it only prints the plan +
 * preflight (dry-run, writes nothing on either side). With
 * --yes it snapshots a release, switches the current pointer
 * atomically, runs the restore drill as a hook, and
 * auto-rolls-back if the drill fails. --rollback returns to
 * the previous release (hash-verified first); --restore-drill
 * runs the drill alone.
 *
 * Targets: local (this machine), server (SSH/rsync to
 * --host + --remote-path; key/agent auth only, never a
 * password), local-dir (the same server path against a local
 * directory — the fake/localhost proof target). Anything else
 * is refused with a coded error, never faked.
 */
final class SliceDeployCommand extends Command
{
    use JsonOutput;

    protected $signature = 'slice:deploy
                            {--target=local : Deploy target: local, server (SSH/rsync), or local-dir (fake server dir)}
                            {--host= : SSH host or user@host/alias (server target)}
                            {--remote-path= : Remote deploy root (server/local-dir target)}
                            {--port=22 : SSH port (server target)}
                            {--identity= : SSH identity file path (server target; key material is never read)}
                            {--dry-run : Print plan + preflight, write nothing}
                            {--yes : Execute the deploy (without it, plan only)}
                            {--rollback : Roll back to the previous release}
                            {--restore-drill : Run the restore drill on the current release}
                            {--path= : Deploy root (default: <base>/.slice-deploy)}
                            {--base= : App base path (default: base_path())}
                            {--keep=5 : Releases to retain after a deploy}
                            {--json : Emit one JSON object instead of text}';

    protected $description = 'Deploy: preflight, snapshot, drill, rollback';

    public function handle(): int
    {
        $this->beginJson();

        $target = (string) $this->option('target');
        if (! in_array($target, ['local', 'server', 'local-dir'], true)) {
            return $this->codedError('E_TARGET_UNSUPPORTED',
                'Targets: local, server (SSH/rsync), local-dir. "'.$target.'" is not implemented, not faked here.',
                self::FAILURE);
        }

        $base = (string) ($this->option('base') ?: base_path());
        $root = (string) ($this->option('path') ?: $base.'/.slice-deploy');

        if ($target !== 'local') {
            return $this->handleRemote($target, $base, $root);
        }

        $manager = new DeployManager($base, $root);

        if ($this->option('rollback')) {
            $result = $manager->rollback();
            if ($this->wantsJson()) {
                return $this->emitJson($result, ($result['success'] ?? false) ? self::SUCCESS : self::FAILURE);
            }
            if (! ($result['success'] ?? false)) {
                $this->error($result['error']['message']);

                return self::FAILURE;
            }
            $this->info('Rolled back: '.$result['rolled_back_from'].' → '.$result['current_release']);

            return self::SUCCESS;
        }

        if ($this->option('restore-drill')) {
            $drill = $manager->restoreDrill();
            if ($this->wantsJson()) {
                return $this->emitJson(['success' => $drill['ok']] + $drill, $drill['ok'] ? self::SUCCESS : self::FAILURE);
            }
            foreach ($drill['steps'] as $step) {
                $this->line(($step['ok'] ? '✓ ' : '✗ ').$step['name'].': '.$step['detail']);
            }

            return $drill['ok'] ? self::SUCCESS : self::FAILURE;
        }

        $checks = $manager->preflight();
        $passed = DeployManager::preflightPassed($checks);

        if ($this->option('dry-run') || ! $this->option('yes')) {
            $payload = ['success' => $passed, 'dry_run' => true,
                'plan' => $manager->plan(), 'preflight' => $checks,
                'next' => 'Re-run with --yes to execute.'];
            if ($this->wantsJson()) {
                return $this->emitJson($payload, $passed ? self::SUCCESS : self::FAILURE);
            }
            $this->info('Deploy plan (dry-run — nothing written):');
            foreach ($payload['plan']['steps'] as $step) {
                $this->line('  → '.$step);
            }
            $this->printChecks($checks);
            $this->line($payload['next']);

            return $passed ? self::SUCCESS : self::FAILURE;
        }

        $result = $manager->deploy(max(1, (int) $this->option('keep')));
        if ($this->wantsJson()) {
            return $this->emitJson($result, ($result['success'] ?? false) ? self::SUCCESS : self::FAILURE);
        }
        $this->printChecks($result['preflight'] ?? $checks);
        if (! ($result['success'] ?? false)) {
            $this->error('Deploy failed at stage: '.($result['stage'] ?? 'unknown')
                .(isset($result['auto_rolled_back']) ? ' (auto-rolled-back: '.($result['auto_rolled_back'] ? 'yes' : 'no').')' : ''));

            return self::FAILURE;
        }
        $this->info('Deployed release '.$result['release'].' (previous: '.($result['previous'] ?? 'none').', drill: PASS)');

        return self::SUCCESS;
    }

    private function handleRemote(string $target, string $base, string $root): int
    {
        $remotePath = (string) ($this->option('remote-path') ?: '');
        if ($remotePath === '' || ! ServerDeployManager::isSafeRemoteRoot($remotePath)) {
            return $this->codedError('E_TARGET_CONFIG',
                '--remote-path is required and must be a plain path (no spaces, no "..", not "/").',
                self::FAILURE);
        }
        if ($target === 'server') {
            $host = (string) ($this->option('host') ?: '');
            if ($host === '' || ! ServerDeployManager::isSafeHost($host)) {
                return $this->codedError('E_TARGET_CONFIG',
                    '--host is required for --target=server (user@host or an ssh config alias).',
                    self::FAILURE);
            }
            $transport = new SshDeployTransport($host,
                max(1, (int) $this->option('port')),
                (string) ($this->option('identity') ?: '') ?: null);
        } else {
            $transport = new LocalDirDeployTransport;
        }
        $manager = new ServerDeployManager($base, $root, $remotePath, $transport);

        if ($this->option('rollback')) {
            $result = $manager->rollback();
            if ($this->wantsJson()) {
                return $this->emitJson($result, ($result['success'] ?? false) ? self::SUCCESS : self::FAILURE);
            }
            if (! ($result['success'] ?? false)) {
                $this->error($result['error']['message']);

                return self::FAILURE;
            }
            $this->info('Rolled back: '.$result['rolled_back_from'].' → '.$result['current_release']);

            return self::SUCCESS;
        }

        if ($this->option('restore-drill')) {
            $drill = $manager->restoreDrill();
            if ($this->wantsJson()) {
                return $this->emitJson(['success' => $drill['ok'], 'target' => $target] + $drill,
                    $drill['ok'] ? self::SUCCESS : self::FAILURE);
            }
            foreach ($drill['steps'] as $step) {
                $this->line(($step['ok'] ? '✓ ' : '✗ ').$step['name'].': '.$step['detail']);
            }

            return $drill['ok'] ? self::SUCCESS : self::FAILURE;
        }

        if ($this->option('dry-run') || ! $this->option('yes')) {
            $payload = $manager->dryRun();
            if ($this->wantsJson()) {
                return $this->emitJson($payload, $payload['success'] ? self::SUCCESS : self::FAILURE);
            }
            $this->info('Deploy plan ('.$target.', dry-run — nothing written):');
            foreach ($payload['plan']['steps'] as $step) {
                $this->line('  → '.$step);
            }
            $this->printChecks($payload['preflight']);
            $this->line($payload['next']);

            return $payload['success'] ? self::SUCCESS : self::FAILURE;
        }

        $result = $manager->deploy(max(1, (int) $this->option('keep')));
        if ($this->wantsJson()) {
            return $this->emitJson($result, ($result['success'] ?? false) ? self::SUCCESS : self::FAILURE);
        }
        $this->printChecks($result['preflight'] ?? []);
        if (! ($result['success'] ?? false)) {
            $this->error('Deploy failed at stage: '.($result['stage'] ?? 'unknown')
                .(isset($result['auto_rolled_back']) ? ' (auto-rolled-back: '.($result['auto_rolled_back'] ? 'yes' : 'no').')' : ''));

            return self::FAILURE;
        }
        $this->info('Deployed release '.$result['release'].' to '.$remotePath
            .' (previous: '.($result['previous'] ?? 'none').', drill: PASS)');

        return self::SUCCESS;
    }

    /** @param list<array{name: string, ok: bool, severity: string, detail: string}> $checks */
    private function printChecks(array $checks): void
    {
        foreach ($checks as $c) {
            $mark = $c['ok'] ? '✓' : ($c['severity'] === 'error' ? '✗' : '!');
            $this->line("  {$mark} {$c['name']}: {$c['detail']}");
        }
    }
}
