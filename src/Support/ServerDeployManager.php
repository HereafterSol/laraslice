<?php

declare(strict_types=1);

namespace LaraSlice\Support;

/**
 * Server deploy target (Round 3 Item 4): the local deploy's
 * snapshot + atomic pointer + restore-drill + rollback discipline,
 * carried to a server over a DeployTransport (SSH/rsync in
 * production, a local directory for proof).
 *
 * Flow (--yes): local preflight → local snapshot release (the same
 * DeployManager, .env never snapshotted) → rsync release to
 * <remote>/releases/.tmp-<id> → remote hash-verify + rename into
 * releases/<id> → atomic current.json pointer switch (tmp+rename,
 * symlink best-effort atomic) → remote restore drill → drill
 * failure auto-rolls-back to the previous release → prune.
 *
 * Dry-run (default) writes nothing on either side: local
 * preflight, read-only remote preflight, and an rsync --dry-run
 * preview of the snapshot files. --rollback and --restore-drill
 * operate on the remote state alone, hash-verified first.
 *
 * Remote layout mirrors local: releases/<id>/{manifest.json,
 * files.sha256, files/...}, current.json pointer, current symlink.
 * Remote scripts are POSIX sh, take positional args only, and
 * report key=value lines.
 */
final class ServerDeployManager
{
    public function __construct(
        private string $basePath,
        private string $localRoot,
        private string $remoteRoot,
        private DeployTransport $transport,
    ) {
    }

    /** Remote root / host values that are safe as positional args. */
    public static function isSafeRemoteRoot(string $root): bool
    {
        return (bool) preg_match('#^[A-Za-z0-9/._~+-]+$#', $root)
            && ! str_contains($root, '..')
            && $root !== '/';
    }

    public static function isSafeHost(string $host): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9@._-]+$/', $host)
            && ! str_starts_with($host, '-');
    }

    /** @return array<string, mixed> */
    public function plan(): array
    {
        $local = new DeployManager($this->basePath, $this->localRoot);

        return [
            'target' => $this->transport->kind(),
            'transport' => $this->transport->describe(),
            'base_path' => $this->basePath,
            'local_root' => $this->localRoot,
            'remote_root' => $this->remoteRoot,
            'snapshot_files' => $local->plan()['snapshot_files'],
            'steps' => ['preflight', 'snapshot_release', 'transfer_release',
                'verify_and_switch_pointer', 'restore_drill', 'prune_old_releases'],
            'transfer_argv' => $this->transport->transferArgv(
                $this->localRoot.'/releases/<id>',
                $this->remoteRoot.'/releases/.tmp-<id>'),
        ];
    }

    /**
     * Dry-run: local + remote preflight (read-only) and an rsync
     * --dry-run preview. Writes nothing on either side.
     *
     * @return array<string, mixed>
     */
    public function dryRun(): array
    {
        $checks = (new DeployManager($this->basePath, $this->localRoot))->preflight();
        $remote = $this->remotePreflight();
        $checks = array_merge($checks, $remote['checks']);

        $preview = null;
        if (is_dir($this->basePath)) {
            // Preview the snapshot files landing in a release dir.
            // rsync --dry-run creates nothing remotely.
            $snapshot = $this->plan()['snapshot_files'];
            $preview = $this->transport->transfer(
                $this->basePath,
                $this->remoteRoot.'/releases/.dry-run',
                dryRun: true,
                includeOnly: $snapshot);
            $lines = array_values(array_filter(array_map('trim',
                explode("\n", trim($preview['stdout'])))));
            $preview = ['argv' => $preview['argv'], 'exit' => $preview['exit'],
                'snapshot_changes' => $lines,
                'note' => 'rsync --dry-run preview; nothing written'];
        }

        return ['success' => DeployManager::preflightPassed($checks),
            'dry_run' => true, 'plan' => $this->plan(),
            'preflight' => $checks, 'remote' => $remote['state'],
            'transfer_preview' => $preview,
            'next' => 'Re-run with --yes to execute.'];
    }

    /** @return array<string, mixed> */
    public function deploy(int $keep = 5): array
    {
        $local = new DeployManager($this->basePath, $this->localRoot);
        $checks = $local->preflight();
        $remote = $this->remotePreflight();
        $checks = array_merge($checks, $remote['checks']);
        if (! DeployManager::preflightPassed($checks)) {
            return ['success' => false, 'stage' => 'preflight',
                'target' => $this->transport->kind(), 'preflight' => $checks];
        }
        $previous = $remote['state']['current_release'] ?? null;

        // 1. Local snapshot release (drill-verified locally too).
        $snapshot = $local->deploy($keep);
        if (! ($snapshot['success'] ?? false)) {
            return ['success' => false, 'stage' => 'snapshot',
                'target' => $this->transport->kind(),
                'snapshot' => $snapshot, 'preflight' => $checks];
        }
        $id = (string) $snapshot['release'];
        $releaseDir = $this->localRoot.'/releases/'.$id;
        $this->writeChecksums($releaseDir, $snapshot['files'] ?? []);

        // 2. Transfer to a tmp release dir on the remote.
        $tmpRemote = $this->remoteRoot.'/releases/.tmp-'.$id;
        $mkdir = $this->transport->runScript(
            'mkdir -p "$1" && echo ok=1', [$tmpRemote]);
        if ($mkdir['exit'] !== 0) {
            return $this->failure('remote_mkdir', $id, $previous, $mkdir, $checks);
        }
        $transfer = $this->transport->transfer($releaseDir, $tmpRemote);
        if ($transfer['exit'] !== 0) {
            return $this->failure('transfer', $id, $previous, $transfer, $checks);
        }

        // 3. Remote verify + rename + atomic pointer switch.
        $pointer = json_encode([
            'release' => $id, 'previous' => $previous,
            'manifest_sha256' => $snapshot['manifest_sha256'] ?? null,
            'deployed_at' => gmdate('c'),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
        $finalize = $this->transport->runScript(self::finalizeScript(),
            [$this->remoteRoot, $id, $pointer]);
        if ($finalize['exit'] !== 0) {
            return $this->failure('verify_and_switch', $id, $previous, $finalize, $checks);
        }

        // 4. Remote restore drill; failure auto-rolls-back.
        $drill = $this->restoreDrill();
        if (! $drill['ok']) {
            $rolledBack = false;
            if ($previous !== null) {
                $rb = $this->rollback();
                $rolledBack = (bool) ($rb['success'] ?? false);
            }

            return ['success' => false, 'stage' => 'restore_drill',
                'target' => $this->transport->kind(), 'release' => $id,
                'previous' => $previous, 'drill' => $drill,
                'auto_rolled_back' => $rolledBack, 'preflight' => $checks];
        }

        // 5. Prune old remote releases (current+previous protected).
        $pruned = $this->pruneRemote($keep, $id, $previous);

        return ['success' => true, 'target' => $this->transport->kind(),
            'transport' => $this->transport->describe(),
            'remote_root' => $this->remoteRoot,
            'release' => $id, 'previous' => $previous,
            'manifest_sha256' => $snapshot['manifest_sha256'] ?? null,
            'files' => $snapshot['files'] ?? [],
            'drill' => $drill, 'pruned' => $pruned, 'preflight' => $checks];
    }

    /** @return array<string, mixed> */
    public function rollback(): array
    {
        $result = $this->transport->runScript(self::rollbackScript(), [$this->remoteRoot]);
        $kv = self::parseKv($result['stdout']);
        if ($result['exit'] !== 0) {
            return ['success' => false, 'target' => $this->transport->kind(),
                'error' => ['code' => $kv['error'] ?? 'E_REMOTE_ROLLBACK_FAILED',
                    'message' => trim($result['stderr']) ?: 'Remote rollback failed.']];
        }

        return ['success' => true, 'target' => $this->transport->kind(),
            'rolled_back_from' => $kv['rolled_back_from'] ?? null,
            'current_release' => $kv['current_release'] ?? null];
    }

    /** @return array{ok: bool, release: ?string, steps: list<array{name: string, ok: bool, detail: string}>} */
    public function restoreDrill(): array
    {
        $result = $this->transport->runScript(self::drillScript(), [$this->remoteRoot]);
        $kv = self::parseKv($result['stdout']);
        $steps = [];
        foreach (['hash_verify', 'restore_to_scratch'] as $name) {
            if (isset($kv[$name])) {
                $steps[] = ['name' => $name, 'ok' => $kv[$name] === 'ok',
                    'detail' => $kv[$name.'_detail'] ?? $kv[$name]];
            }
        }
        if ($steps === []) {
            $steps[] = ['name' => 'current_pointer', 'ok' => false,
                'detail' => trim($result['stderr']) ?: 'no current release deployed'];
        }

        return ['ok' => $result['exit'] === 0 && ($kv['drill'] ?? '') === 'ok',
            'release' => $kv['release'] ?? null, 'steps' => $steps];
    }

    // ------------------------------------------------------------ remote

    /** @return array{checks: list<array{name: string, ok: bool, severity: string, detail: string}>, state: array<string, ?string>} */
    private function remotePreflight(): array
    {
        $result = $this->transport->runScript(self::preflightScript(), [$this->remoteRoot]);
        $kv = self::parseKv($result['stdout']);
        $reachable = $result['exit'] === 0;
        $checks = [
            $this->check('remote_reachable', $reachable, 'error',
                $this->transport->describe().($reachable ? ' reachable' : ' UNREACHABLE: '.trim($result['stderr']))),
            $this->check('remote_root', ($kv['root_writable'] ?? '') === '1'
                || ($kv['root_parent_writable'] ?? '') === '1', 'error',
                'remote root '.$this->remoteRoot.(($kv['root_exists'] ?? '') === '1'
                    ? ' exists' : ' will be created')),
            $this->check('remote_sha256sum', ($kv['sha256sum'] ?? '') === '1', 'error',
                'sha256sum '.(($kv['sha256sum'] ?? '') === '1' ? 'available' : 'MISSING on remote')),
        ];

        return ['checks' => $checks, 'state' => [
            'current_release' => ($kv['current_release'] ?? '') !== '' ? $kv['current_release'] : null,
            'previous_release' => ($kv['previous_release'] ?? '') !== '' ? $kv['previous_release'] : null,
        ]];
    }

    /** @return list<string> */
    private function pruneRemote(int $keep, string $current, ?string $previous): array
    {
        if ($keep < 1) {
            return [];
        }
        $list = $this->transport->runScript(
            'ls -1 "$1/releases" 2>/dev/null | grep -v "^\." || true',
            [$this->remoteRoot]);
        $releases = array_values(array_filter(array_map('trim',
            explode("\n", trim($list['stdout'])))));
        sort($releases);
        $protected = array_filter([$current, $previous]);
        $pruned = [];
        while (count($releases) > $keep) {
            $oldest = array_shift($releases);
            if (in_array($oldest, $protected, true)
                || ! preg_match('/^[A-Za-z0-9-]+$/', (string) $oldest)) {
                continue;
            }
            $rm = $this->transport->runScript(
                'rm -rf "$1/releases/$2" && echo ok=1',
                [$this->remoteRoot, (string) $oldest]);
            if ($rm['exit'] === 0) {
                $pruned[] = (string) $oldest;
            }
        }

        return $pruned;
    }

    /** files.sha256 beside manifest.json: "<sha>  <rel>" per snapshot file. */
    private function writeChecksums(string $releaseDir, array $files): void
    {
        $lines = [];
        foreach ($files as $rel => $sha) {
            $lines[] = $sha.'  '.$rel;
        }
        file_put_contents($releaseDir.'/files.sha256', implode("\n", $lines)."\n");
    }

    /** @param array{exit: int, stdout: string, stderr: string} $step */
    private function failure(string $stage, string $id, ?string $previous, array $step, array $checks): array
    {
        return ['success' => false, 'stage' => $stage,
            'target' => $this->transport->kind(), 'release' => $id,
            'previous' => $previous,
            'error' => ['code' => 'E_REMOTE_STEP_FAILED',
                'message' => trim($step['stderr']) ?: trim($step['stdout'])],
            'preflight' => $checks];
    }

    /** @return array{name: string, ok: bool, severity: string, detail: string} */
    private function check(string $name, bool $ok, string $severity, string $detail): array
    {
        return ['name' => $name, 'ok' => $ok, 'severity' => $severity, 'detail' => $detail];
    }

    /** @return array<string, string> */
    private static function parseKv(string $stdout): array
    {
        $kv = [];
        foreach (explode("\n", $stdout) as $line) {
            if (preg_match('/^([a-z0-9_]+)=(.*)$/', trim($line), $m)) {
                $kv[$m[1]] = trim($m[2]);
            }
        }

        return $kv;
    }

    // ------------------------------------------------------------- scripts

    private static function preflightScript(): string
    {
        return <<<'SH'
root="$1"
if [ -d "$root" ]; then echo root_exists=1; else echo root_exists=0; fi
if [ -d "$root" ] && [ -w "$root" ]; then echo root_writable=1; else echo root_writable=0; fi
parent=$(dirname "$root")
if [ -d "$parent" ] && [ -w "$parent" ]; then echo root_parent_writable=1; else echo root_parent_writable=0; fi
if command -v sha256sum >/dev/null 2>&1; then echo sha256sum=1; else echo sha256sum=0; fi
if [ -f "$root/current.json" ]; then
  echo "current_release=$(sed -n 's/.*"release": *"\([^"]*\)".*/\1/p' "$root/current.json" | head -1)"
  echo "previous_release=$(sed -n 's/.*"previous": *"\([^"]*\)".*/\1/p' "$root/current.json" | head -1)"
fi
SH;
    }

    private static function finalizeScript(): string
    {
        return <<<'SH'
set -eu
root="$1"; id="$2"; pointer="$3"
tmp="$root/releases/.tmp-$id"
dest="$root/releases/$id"
[ -d "$tmp" ] || { echo "tmp release missing" >&2; exit 1; }
[ ! -e "$dest" ] || { echo "release already exists: $id" >&2; exit 1; }
(cd "$tmp/files" && sha256sum -c ../files.sha256 >/dev/null) || { echo "hash verification failed for $id" >&2; exit 1; }
mv "$tmp" "$dest"
printf '%s' "$pointer" > "$root/.current.json.tmp"
mv "$root/.current.json.tmp" "$root/current.json"
ln -sfn "releases/$id" "$root/.current.tmp" 2>/dev/null || true
if [ -L "$root/.current.tmp" ]; then
  mv -Tf "$root/.current.tmp" "$root/current" 2>/dev/null || { rm -f "$root/current"; mv "$root/.current.tmp" "$root/current"; }
fi
echo "release=$id"
SH;
    }

    private static function drillScript(): string
    {
        return <<<'SH'
root="$1"
[ -f "$root/current.json" ] || { echo "no current release deployed" >&2; exit 1; }
id=$(sed -n 's/.*"release": *"\([^"]*\)".*/\1/p' "$root/current.json" | head -1)
echo "release=$id"
rel="$root/releases/$id"
if (cd "$rel/files" && sha256sum -c ../files.sha256 >/dev/null 2>&1); then
  echo hash_verify=ok
  echo "hash_verify_detail=release $id hashes verify"
else
  echo hash_verify=fail
  echo "hash_verify_detail=release $id TAMPERED or incomplete"
  echo drill=fail
  exit 1
fi
scratch=$(mktemp -d "$root/.drill.XXXXXX")
trap 'rm -rf "$scratch"' EXIT
cp -R "$rel/files/." "$scratch/"
root_abs=$(cd "$root" && pwd)
if (cd "$scratch" && sha256sum -c "$root_abs/releases/$id/files.sha256" >/dev/null 2>&1); then
  echo restore_to_scratch=ok
  echo "restore_to_scratch_detail=restored copy hashes identical, scratch removed"
  echo drill=ok
else
  echo restore_to_scratch=fail
  echo "restore_to_scratch_detail=restored copy diverged"
  echo drill=fail
  exit 1
fi
SH;
    }

    private static function rollbackScript(): string
    {
        return <<<'SH'
root="$1"
[ -f "$root/current.json" ] || { echo error=E_NO_PREVIOUS_RELEASE; echo "No current release." >&2; exit 3; }
current=$(sed -n 's/.*"release": *"\([^"]*\)".*/\1/p' "$root/current.json" | head -1)
previous=$(sed -n 's/.*"previous": *"\([^"]*\)".*/\1/p' "$root/current.json" | head -1)
if [ -z "$previous" ]; then echo error=E_NO_PREVIOUS_RELEASE; echo "No previous release to roll back to." >&2; exit 3; fi
rel="$root/releases/$previous"
if ! (cd "$rel/files" && sha256sum -c ../files.sha256 >/dev/null 2>&1); then
  echo error=E_RELEASE_TAMPERED
  echo "Refusing rollback: release $previous fails hash verification." >&2
  exit 4
fi
grand=$(sed -n 's/.*"previous": *"\([^"]*\)".*/\1/p' "$rel/manifest.json" | head -1)
manifest_sha=$(sha256sum "$rel/manifest.json" | cut -d' ' -f1)
now=$(date -u +%Y-%m-%dT%H:%M:%SZ)
if [ -n "$grand" ]; then prev_json="\"$grand\""; else prev_json="null"; fi
printf '{\n    "release": "%s",\n    "previous": %s,\n    "manifest_sha256": "%s",\n    "deployed_at": "%s"\n}\n' "$previous" "$prev_json" "$manifest_sha" "$now" > "$root/.current.json.tmp"
mv "$root/.current.json.tmp" "$root/current.json"
ln -sfn "releases/$previous" "$root/.current.tmp" 2>/dev/null || true
if [ -L "$root/.current.tmp" ]; then
  mv -Tf "$root/.current.tmp" "$root/current" 2>/dev/null || { rm -f "$root/current"; mv "$root/.current.tmp" "$root/current"; }
fi
echo "rolled_back_from=$current"
echo "current_release=$previous"
SH;
    }
}
