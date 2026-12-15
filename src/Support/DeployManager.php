<?php

declare(strict_types=1);

namespace LaraSlice\Support;

/**
 * Local one-click deploy (Round 2 WS4): preflight → snapshot
 * release → atomic pointer switch → restore-drill hook, with
 * rollback to the previous release. Pure filesystem, no
 * Laravel facades, so it is unit-testable and host-agnostic.
 *
 * Honest scope: this deploys a *local* release directory
 * (manifest + snapshotted files + current pointer). It does
 * NOT push to a server — SSH/rsync/container rollout is a
 * host decision and stays Left; `slice:deploy --target=...`
 * refuses anything but `local` instead of pretending.
 * Secrets are never snapshotted (.env is checked for presence
 * in preflight, never copied).
 */
final class DeployManager
{
    /** @var list<string> relative paths snapshotted per release */
    private array $snapshotPaths;

    /**
     * @param  list<string>  $snapshotPaths
     */
    public function __construct(
        private string $basePath,
        private string $deployRoot,
        array $snapshotPaths = ['composer.json', 'composer.lock'],
    ) {
        $this->snapshotPaths = array_values(array_filter(
            $snapshotPaths,
            static fn (string $p): bool => basename($p) !== '.env'
        ));
    }

    /** @return list<array{name: string, ok: bool, severity: string, detail: string}> */
    public function preflight(): array
    {
        $checks = [];
        $checks[] = $this->check('php_version', version_compare(PHP_VERSION, '8.2.0', '>='), 'error',
            'PHP '.PHP_VERSION.' (floor 8.2)');
        $checks[] = $this->check('composer_lock', is_file($this->basePath.'/composer.lock'), 'error',
            'composer.lock '.(is_file($this->basePath.'/composer.lock') ? 'present' : 'MISSING'));
        $checks[] = $this->check('artisan', is_file($this->basePath.'/artisan'), 'warn',
            'artisan '.(is_file($this->basePath.'/artisan') ? 'present' : 'not found (package tree?)'));
        $checks[] = $this->check('env_present', is_file($this->basePath.'/.env'), 'warn',
            '.env '.(is_file($this->basePath.'/.env') ? 'present (never snapshotted)' : 'absent'));
        $checks[] = $this->check('sbom_present', is_file($this->basePath.'/sbom.cdx.json'), 'warn',
            'sbom.cdx.json '.(is_file($this->basePath.'/sbom.cdx.json') ? 'present' : 'absent — run slice:sbom'));
        $writable = is_dir($this->deployRoot)
            ? is_writable($this->deployRoot)
            : is_writable(dirname($this->deployRoot)) || @mkdir($this->deployRoot, 0775, true);
        $checks[] = $this->check('deploy_root_writable', (bool) $writable, 'error',
            'deploy root '.$this->deployRoot);
        $current = $this->current();
        if ($current !== null) {
            $verify = $this->verifyRelease((string) $current['release']);
            $checks[] = $this->check('current_release_intact', $verify['ok'], 'error',
                'current release '.$current['release'].($verify['ok'] ? ' hashes verify' : ' TAMPERED: '.implode(', ', $verify['bad'])));
        }

        return $checks;
    }

    public static function preflightPassed(array $checks): bool
    {
        foreach ($checks as $c) {
            if (! $c['ok'] && $c['severity'] === 'error') {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, mixed> */
    public function plan(): array
    {
        $current = $this->current();

        return [
            'target' => 'local',
            'base_path' => $this->basePath,
            'deploy_root' => $this->deployRoot,
            'current_release' => $current['release'] ?? null,
            'snapshot_files' => array_values(array_filter(
                $this->snapshotPaths,
                fn (string $p): bool => is_file($this->basePath.'/'.$p)
            )),
            'steps' => ['preflight', 'snapshot_release', 'switch_pointer', 'restore_drill', 'prune_old_releases'],
        ];
    }

    /**
     * Execute a local deploy. On restore-drill failure the
     * pointer is rolled back automatically and success=false.
     *
     * @return array<string, mixed>
     */
    public function deploy(int $keep = 5): array
    {
        $checks = $this->preflight();
        if (! self::preflightPassed($checks)) {
            return ['success' => false, 'stage' => 'preflight', 'preflight' => $checks];
        }

        $previous = $this->current()['release'] ?? null;
        $id = gmdate('YmdHis').'-'.substr(hash('sha256', $this->snapshotDigest().microtime(true)), 0, 8);
        $releaseDir = $this->deployRoot.'/releases/'.$id;
        mkdir($releaseDir.'/files', 0775, true);

        $files = [];
        foreach ($this->snapshotPaths as $rel) {
            $src = $this->basePath.'/'.$rel;
            if (! is_file($src)) {
                continue;
            }
            $dst = $releaseDir.'/files/'.$rel;
            if (! is_dir(dirname($dst))) {
                mkdir(dirname($dst), 0775, true);
            }
            copy($src, $dst);
            $files[$rel] = hash_file('sha256', $dst);
        }

        $manifest = [
            'release' => $id,
            'created_at' => gmdate('c'),
            'php' => PHP_VERSION,
            'previous' => $previous,
            'files' => $files,
        ];
        $manifestJson = (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        file_put_contents($releaseDir.'/manifest.json', $manifestJson."\n");
        $manifestSha = hash('sha256', $manifestJson."\n");

        $this->switchPointer($id, $previous, $manifestSha);

        $drill = $this->restoreDrill();
        if (! $drill['ok']) {
            $rolledBack = $previous !== null && $this->switchTo((string) $previous);

            return ['success' => false, 'stage' => 'restore_drill', 'release' => $id,
                'drill' => $drill, 'auto_rolled_back' => $rolledBack, 'preflight' => $checks];
        }

        $pruned = $this->prune($keep);

        return ['success' => true, 'release' => $id, 'previous' => $previous,
            'manifest_sha256' => $manifestSha, 'files' => $files,
            'drill' => $drill, 'pruned' => $pruned, 'preflight' => $checks];
    }

    /** @return array<string, mixed> */
    public function rollback(): array
    {
        $current = $this->current();
        if ($current === null || empty($current['previous'])) {
            return ['success' => false, 'error' => ['code' => 'E_NO_PREVIOUS_RELEASE',
                'message' => 'No previous release to roll back to.']];
        }
        $target = (string) $current['previous'];
        $verify = $this->verifyRelease($target);
        if (! $verify['ok']) {
            return ['success' => false, 'error' => ['code' => 'E_RELEASE_TAMPERED',
                'message' => 'Refusing rollback: release '.$target.' fails hash verification ('.implode(', ', $verify['bad']).').']];
        }
        $this->switchTo($target);

        return ['success' => true, 'rolled_back_from' => $current['release'], 'current_release' => $target];
    }

    /**
     * Restore drill: verify current release hashes, restore its
     * files into a scratch dir, re-hash, compare, clean up.
     *
     * @return array{ok: bool, release: ?string, steps: list<array{name: string, ok: bool, detail: string}>}
     */
    public function restoreDrill(): array
    {
        $current = $this->current();
        if ($current === null) {
            return ['ok' => false, 'release' => null, 'steps' => [
                ['name' => 'current_pointer', 'ok' => false, 'detail' => 'no current release deployed'],
            ]];
        }
        $id = (string) $current['release'];
        $steps = [];
        $verify = $this->verifyRelease($id);
        $steps[] = ['name' => 'hash_verify', 'ok' => $verify['ok'],
            'detail' => $verify['ok'] ? count($verify['files']).' file(s) verify' : 'bad: '.implode(', ', $verify['bad'])];

        $scratch = $this->deployRoot.'/.drill-'.bin2hex(random_bytes(4));
        mkdir($scratch, 0775, true);
        $restoredOk = true;
        try {
            foreach ($verify['files'] as $rel => $sha) {
                $dst = $scratch.'/'.$rel;
                if (! is_dir(dirname($dst))) {
                    mkdir(dirname($dst), 0775, true);
                }
                copy($this->deployRoot.'/releases/'.$id.'/files/'.$rel, $dst);
                if (hash_file('sha256', $dst) !== $sha) {
                    $restoredOk = false;
                }
            }
        } finally {
            $this->removeTree($scratch);
        }
        $steps[] = ['name' => 'restore_to_scratch', 'ok' => $restoredOk,
            'detail' => $restoredOk ? 'restored copy hashes identical, scratch removed' : 'restored copy diverged'];

        return ['ok' => $verify['ok'] && $restoredOk, 'release' => $id, 'steps' => $steps];
    }

    /** @return array{ok: bool, files: array<string, string>, bad: list<string>} */
    public function verifyRelease(string $id): array
    {
        $manifestPath = $this->deployRoot.'/releases/'.$id.'/manifest.json';
        if (! is_file($manifestPath)) {
            return ['ok' => false, 'files' => [], 'bad' => ['manifest.json missing']];
        }
        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $files = is_array($manifest['files'] ?? null) ? $manifest['files'] : [];
        $bad = [];
        foreach ($files as $rel => $sha) {
            $path = $this->deployRoot.'/releases/'.$id.'/files/'.$rel;
            if (! is_file($path) || hash_file('sha256', $path) !== $sha) {
                $bad[] = (string) $rel;
            }
        }

        return ['ok' => $bad === [], 'files' => $files, 'bad' => $bad];
    }

    /** @return array<string, mixed>|null */
    public function current(): ?array
    {
        $path = $this->deployRoot.'/current.json';
        if (! is_file($path)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) && isset($data['release']) ? $data : null;
    }

    private function switchTo(string $id): bool
    {
        $manifestPath = $this->deployRoot.'/releases/'.$id.'/manifest.json';
        if (! is_file($manifestPath)) {
            return false;
        }
        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $this->switchPointer($id, $manifest['previous'] ?? null, hash_file('sha256', $manifestPath));

        return true;
    }

    private function switchPointer(string $id, ?string $previous, string $manifestSha): void
    {
        if (! is_dir($this->deployRoot)) {
            mkdir($this->deployRoot, 0775, true);
        }
        $pointer = ['release' => $id, 'previous' => $previous,
            'manifest_sha256' => $manifestSha, 'deployed_at' => gmdate('c')];
        $tmp = $this->deployRoot.'/.current.json.tmp';
        file_put_contents($tmp, json_encode($pointer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
        rename($tmp, $this->deployRoot.'/current.json');
        // Best-effort convenience symlink; pointer file is truth
        // (symlinks are not portable to every host).
        $link = $this->deployRoot.'/current';
        if (is_link($link) || file_exists($link)) {
            @unlink($link);
        }
        @symlink($this->deployRoot.'/releases/'.$id, $link);
    }

    /** @return list<string> pruned release ids */
    private function prune(int $keep): array
    {
        $dir = $this->deployRoot.'/releases';
        if ($keep < 1 || ! is_dir($dir)) {
            return [];
        }
        $releases = array_values(array_filter(scandir($dir) ?: [], static fn ($e) => $e[0] !== '.'));
        sort($releases);
        $current = $this->current();
        $protected = array_filter([$current['release'] ?? null, $current['previous'] ?? null]);
        $pruned = [];
        while (count($releases) > $keep) {
            $oldest = array_shift($releases);
            if (in_array($oldest, $protected, true)) {
                continue;
            }
            $this->removeTree($dir.'/'.$oldest);
            $pruned[] = $oldest;
        }

        return $pruned;
    }

    private function snapshotDigest(): string
    {
        $parts = [];
        foreach ($this->snapshotPaths as $rel) {
            $path = $this->basePath.'/'.$rel;
            $parts[] = $rel.':'.(is_file($path) ? hash_file('sha256', $path) : 'absent');
        }

        return implode('|', $parts);
    }

    /** @return array{name: string, ok: bool, severity: string, detail: string} */
    private function check(string $name, bool $ok, string $severity, string $detail): array
    {
        return ['name' => $name, 'ok' => $ok, 'severity' => $severity, 'detail' => $detail];
    }

    private function removeTree(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            // Never follow symlinks (the `current` link points
            // at a release dir; deleting through it would eat
            // the release it points to).
            ($item->isDir() && ! $item->isLink()) ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }
}
