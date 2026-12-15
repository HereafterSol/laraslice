<?php

declare(strict_types=1);

namespace LaraSlice\Support;

/**
 * Transport for the server deploy target (Round 3 Item 4).
 *
 * One interface, two implementations with identical semantics:
 *  - SshDeployTransport: POSIX sh scripts over `ssh host sh -s`,
 *    release transfer over rsync+ssh. Key/agent auth only
 *    (BatchMode=yes) — passwords are never read, prompted for,
 *    or stored by this code; host-key policy stays the user's
 *    own ssh config (never weakened here).
 *  - LocalDirDeployTransport: the same scripts and rsync against
 *    a local directory. This is the fake/localhost proof target:
 *    it exercises the full server path without touching a server.
 *
 * Scripts travel on stdin and take positional args, so no user
 * value is ever interpolated into a shell string locally; the ssh
 * remote command is built with escapeshellarg per argument.
 */
interface DeployTransport
{
    /** Human/JSON description, e.g. "ssh deploy@example.com:22" or "local-dir /tmp/x". */
    public function describe(): string;

    /** Target kind for payloads: "server" or "local-dir". */
    public function kind(): string;

    /**
     * Run a POSIX sh script with positional args.
     *
     * @param  list<string>  $args
     * @return array{exit: int, stdout: string, stderr: string, argv: list<string>}
     */
    public function runScript(string $script, array $args): array;

    /**
     * rsync a local directory's contents to a remote directory
     * (created by the caller first). $dryRun writes nothing.
     *
     * @param  list<string>  $includeOnly  when non-empty, only these
     *                                     relative paths transfer (dry-run previews)
     * @return array{exit: int, stdout: string, stderr: string, argv: list<string>}
     */
    public function transfer(string $localDir, string $remoteDir, bool $dryRun = false, array $includeOnly = []): array;

    /** Argv that transfer() would run — for dry-run plans. @param list<string> $includeOnly @return list<string> */
    public function transferArgv(string $localDir, string $remoteDir, bool $dryRun = false, array $includeOnly = []): array;
}
