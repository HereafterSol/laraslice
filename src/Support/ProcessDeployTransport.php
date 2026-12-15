<?php

declare(strict_types=1);

namespace LaraSlice\Support;

/**
 * Shared proc_open plumbing for deploy transports. Commands are
 * argv arrays (no local shell), stdin carries the script, and
 * output is captured whole — deploy scripts are small and their
 * key=value output is the contract with ServerDeployManager.
 */
abstract class ProcessDeployTransport implements DeployTransport
{
    /** @param list<string> $argv @return array{exit: int, stdout: string, stderr: string, argv: list<string>} */
    protected function runArgv(array $argv, string $stdin = ''): array
    {
        $process = proc_open($argv, [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes);
        if (! is_resource($process)) {
            return ['exit' => 127, 'stdout' => '', 'stderr' => 'proc_open failed', 'argv' => $argv];
        }
        fwrite($pipes[0], $stdin);
        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[2]);

        return ['exit' => proc_close($process), 'stdout' => $stdout,
            'stderr' => $stderr, 'argv' => $argv];
    }
}
