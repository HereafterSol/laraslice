<?php

declare(strict_types=1);

namespace LaraSlice\Target;

/**
 * Adapter sandbox (Phase 1 item 10; topology decision: one
 * Studio, targets are out-of-process adapters speaking
 * JSON-lines). This is the isolation floor every adapter
 * invocation runs under:
 *
 *   - argv execution via proc_open — never a shell, so no
 *     argument can become shell syntax;
 *   - environment scrubbing: the child sees ONLY the
 *     variables the caller explicitly passes plus a minimal
 *     safe set (PATH, LANG/LC_ALL, SystemRoot/TEMP on
 *     Windows). Ambient secrets (APP_KEY, DB credentials,
 *     cloud tokens in the Studio process env) never leak
 *     into an adapter;
 *   - working-directory confinement: cwd must resolve inside
 *     the caller's allowed base directory;
 *   - wall-clock timeout with hard termination;
 *   - stdout/stderr byte caps (a runaway adapter cannot
 *     exhaust memory);
 *   - network isolation when requested AND the platform
 *     supports it (`unshare -n` on Linux) — reported in the
 *     result, never silently assumed.
 *
 * Honest limits: this is OS-process isolation basics, not a
 * security boundary against a hostile adapter binary — a
 * malicious adapter still runs as the same OS user. True
 * hostile-code isolation needs containers/VMs and is a
 * deployment concern; the sandbox stops accidents and
 * ambient-credential leakage, which is the Phase 1 scope.
 */
final class AdapterSandbox
{
    /** @var list<string> */
    private const SAFE_ENV = ['PATH', 'LANG', 'LC_ALL', 'SystemRoot', 'TEMP', 'TMP', 'COMSPEC'];

    /**
     * @param  list<string>  $argv  program + arguments (no shell)
     * @param  array{env?: array<string, string>, timeout?: int, max_output?: int, network?: bool, stdin?: string}  $options
     * @return array{exit: ?int, stdout: string, stderr: string, timed_out: bool, network_isolated: bool, truncated: bool}
     */
    public static function run(array $argv, string $cwd, string $allowedBase, array $options = []): array
    {
        if ($argv === []) {
            throw new \InvalidArgumentException('Adapter argv must not be empty.');
        }
        $realBase = realpath($allowedBase);
        $realCwd = realpath($cwd);
        if ($realBase === false || $realCwd === false || ! str_starts_with($realCwd, $realBase)) {
            throw new \InvalidArgumentException("Adapter working directory [{$cwd}] is outside the allowed base [{$allowedBase}].");
        }

        $env = [];
        foreach (self::SAFE_ENV as $key) {
            $value = getenv($key);
            if ($value !== false) {
                $env[$key] = $value;
            }
        }
        foreach ($options['env'] ?? [] as $key => $value) {
            $env[(string) $key] = (string) $value;
        }

        $networkIsolated = false;
        if (($options['network'] ?? true) === false && self::unshareAvailable()) {
            array_unshift($argv, 'unshare', '-n');
            $networkIsolated = true;
        }

        $timeout = max(1, (int) ($options['timeout'] ?? 30));
        $maxOutput = max(1024, (int) ($options['max_output'] ?? 1024 * 1024));

        $process = proc_open(
            $argv,
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
            $pipes,
            $realCwd,
            $env
        );
        if (! is_resource($process)) {
            throw new \RuntimeException('Failed to start adapter process: '.implode(' ', $argv));
        }
        fwrite($pipes[0], (string) ($options['stdin'] ?? ''));
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = $stderr = '';
        $truncated = false;
        $timedOut = false;
        $exit = null;
        $deadline = microtime(true) + $timeout;
        while (true) {
            $status = proc_get_status($process);
            foreach ([1 => 'stdout', 2 => 'stderr'] as $i => $which) {
                $chunk = stream_get_contents($pipes[$i]);
                if ($chunk !== false && $chunk !== '') {
                    if ($which === 'stdout') {
                        $stdout .= $chunk;
                    } else {
                        $stderr .= $chunk;
                    }
                }
            }
            if (strlen($stdout) > $maxOutput || strlen($stderr) > $maxOutput) {
                $truncated = true;
                $stdout = substr($stdout, 0, $maxOutput);
                $stderr = substr($stderr, 0, $maxOutput);
                proc_terminate($process, 9);
            }
            if (! $status['running']) {
                $exit = $status['exitcode'];
                break;
            }
            if (microtime(true) > $deadline) {
                $timedOut = true;
                proc_terminate($process, 9);
                $exit = null;
                break;
            }
            usleep(20000);
        }
        // Final drain.
        foreach ([1, 2] as $i) {
            $chunk = stream_get_contents($pipes[$i]);
            if ($chunk !== false && $chunk !== '') {
                if ($i === 1) {
                    $stdout .= $chunk;
                } else {
                    $stderr .= $chunk;
                }
            }
            fclose($pipes[$i]);
        }
        proc_close($process);
        if ($truncated) {
            $stdout = substr($stdout, 0, $maxOutput);
            $stderr = substr($stderr, 0, $maxOutput);
        }

        return [
            'exit' => $exit,
            'stdout' => $stdout,
            'stderr' => $stderr,
            'timed_out' => $timedOut,
            'network_isolated' => $networkIsolated,
            'truncated' => $truncated,
        ];
    }

    public static function unshareAvailable(): bool
    {
        static $available = null;
        if ($available === null) {
            $available = false;
            if (PHP_OS_FAMILY === 'Linux') {
                $path = trim((string) shell_exec('command -v unshare 2>/dev/null'));
                $available = $path !== '';
            }
        }

        return $available;
    }
}
