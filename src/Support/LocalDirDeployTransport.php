<?php

declare(strict_types=1);

namespace LaraSlice\Support;

/**
 * Fake/localhost server target: runs the exact scripts and rsync
 * the SSH transport runs, against a local directory. This is how
 * the server path is proven without touching a real server.
 */
final class LocalDirDeployTransport extends ProcessDeployTransport
{
    public function describe(): string
    {
        return 'local-dir';
    }

    public function kind(): string
    {
        return 'local-dir';
    }

    public function runScript(string $script, array $args): array
    {
        return $this->runArgv(array_merge(['sh', '-s', '--'], $args), $script);
    }

    public function transferArgv(string $localDir, string $remoteDir, bool $dryRun = false, array $includeOnly = []): array
    {
        $argv = ['rsync', '-az', '--delete'];
        if ($dryRun) {
            $argv[] = '--dry-run';
            $argv[] = '--itemize-changes';
        }
        foreach ($includeOnly as $rel) {
            $argv[] = '--include='.$rel;
        }
        if ($includeOnly !== []) {
            $argv[] = '--exclude=*';
        }
        $argv[] = rtrim($localDir, '/').'/';
        $argv[] = rtrim($remoteDir, '/').'/';

        return $argv;
    }

    public function transfer(string $localDir, string $remoteDir, bool $dryRun = false, array $includeOnly = []): array
    {
        return $this->runArgv($this->transferArgv($localDir, $remoteDir, $dryRun, $includeOnly));
    }
}
