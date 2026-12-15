<?php

declare(strict_types=1);

namespace LaraSlice\Support;

/**
 * SSH/rsync server transport. Auth is the user's existing ssh
 * setup (agent or identity file) with BatchMode=yes: this code
 * never sees, prompts for, or stores a password or key material.
 * Host-key checking is left to the user's ssh config.
 */
final class SshDeployTransport extends ProcessDeployTransport
{
    public function __construct(
        private string $host,
        private int $port = 22,
        private ?string $identityFile = null,
    ) {
    }

    public function describe(): string
    {
        return 'ssh '.$this->host.':'.$this->port;
    }

    public function kind(): string
    {
        return 'server';
    }

    /** @return list<string> */
    private function sshArgv(): array
    {
        $argv = ['ssh', '-o', 'BatchMode=yes', '-o', 'ConnectTimeout=10',
            '-p', (string) $this->port];
        if ($this->identityFile !== null && $this->identityFile !== '') {
            $argv[] = '-i';
            $argv[] = $this->identityFile;
        }
        $argv[] = $this->host;

        return $argv;
    }

    /** Argv for a script run — exposed for dry-run plans/tests. @param list<string> $args @return list<string> */
    public function scriptArgv(array $args): array
    {
        $remote = 'sh -s --';
        foreach ($args as $arg) {
            $remote .= ' '.escapeshellarg($arg);
        }

        return array_merge($this->sshArgv(), [$remote]);
    }

    public function runScript(string $script, array $args): array
    {
        return $this->runArgv($this->scriptArgv($args), $script);
    }

    public function transferArgv(string $localDir, string $remoteDir, bool $dryRun = false, array $includeOnly = []): array
    {
        $ssh = 'ssh -o BatchMode=yes -o ConnectTimeout=10 -p '.$this->port;
        if ($this->identityFile !== null && $this->identityFile !== '') {
            $ssh .= ' -i '.escapeshellarg($this->identityFile);
        }
        $argv = ['rsync', '-az', '--delete', '-e', $ssh];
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
        $argv[] = $this->host.':'.rtrim($remoteDir, '/').'/';

        return $argv;
    }

    public function transfer(string $localDir, string $remoteDir, bool $dryRun = false, array $includeOnly = []): array
    {
        return $this->runArgv($this->transferArgv($localDir, $remoteDir, $dryRun, $includeOnly));
    }
}
