<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Unit\Target;

use LaraSlice\Target\AdapterSandbox;
use PHPUnit\Framework\TestCase;

/** Phase 1 item 10: adapter sandbox isolation basics. */
final class AdapterSandboxTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir().DIRECTORY_SEPARATOR.'laraslice-sandbox-'.bin2hex(random_bytes(6));
        mkdir($this->base.'/work', 0755, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->base.'/work/*') ?: [] as $f) {
            unlink($f);
        }
        rmdir($this->base.'/work');
        rmdir($this->base);
    }

    public function test_env_is_scrubbed_and_stdin_round_trips(): void
    {
        putenv('LARASLICE_TEST_SECRET=ambient-secret');
        $_SERVER['LARASLICE_TEST_SECRET'] = 'ambient-secret';
        try {
            $result = AdapterSandbox::run(
                [PHP_BINARY, '-r', 'echo json_encode(["env" => getenv("LARASLICE_TEST_SECRET"), "explicit" => getenv("EXPLICIT_OK"), "stdin" => stream_get_contents(STDIN)]);'],
                $this->base.'/work',
                $this->base,
                ['env' => ['EXPLICIT_OK' => 'yes'], 'stdin' => 'hello-adapter']
            );
        } finally {
            putenv('LARASLICE_TEST_SECRET');
            unset($_SERVER['LARASLICE_TEST_SECRET']);
        }
        $this->assertSame(0, $result['exit'], $result['stderr']);
        $data = json_decode($result['stdout'], true);
        $this->assertFalse($data['env'], 'Ambient env must NOT reach the adapter');
        $this->assertSame('yes', $data['explicit']);
        $this->assertSame('hello-adapter', $data['stdin']);
    }

    public function test_cwd_outside_base_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        AdapterSandbox::run([PHP_BINARY, '-r', 'echo 1;'], sys_get_temp_dir(), $this->base);
    }

    public function test_timeout_terminates_and_output_is_capped(): void
    {
        $slow = AdapterSandbox::run([PHP_BINARY, '-r', 'sleep(5);'], $this->base.'/work', $this->base, ['timeout' => 1]);
        $this->assertTrue($slow['timed_out']);
        $this->assertNull($slow['exit']);

        $loud = AdapterSandbox::run([PHP_BINARY, '-r', 'echo str_repeat("x", 100000);'], $this->base.'/work', $this->base, ['max_output' => 4096]);
        $this->assertTrue($loud['truncated']);
        $this->assertLessThanOrEqual(4096, strlen($loud['stdout']));
    }
}
