<?php

namespace LaraSlice\Tests\Feature\Core;

use Illuminate\Support\Facades\Artisan;
use LaraSlice\Support\DeployManager;
use LaraSlice\Tests\TestCase;

/**
 * Round 2 WS4: slice:deploy — dry-run writes nothing, --yes
 * snapshots + switches + drills, rollback is hash-verified,
 * tampering is refused, non-local targets are refused.
 * All against a temp app dir; no real server is touched.
 */
class SliceDeployTest extends TestCase
{
    private string $base;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->base = sys_get_temp_dir().'/slice-deploy-app-'.bin2hex(random_bytes(4));
        $this->root = $this->base.'/.slice-deploy';
        mkdir($this->base, 0775, true);
        file_put_contents($this->base.'/composer.json', '{"name":"acme/app"}');
        file_put_contents($this->base.'/composer.lock', '{"packages":[]}');
        file_put_contents($this->base.'/artisan', "#!/usr/bin/env php\n");
        file_put_contents($this->base.'/.env', "APP_KEY=secret-must-never-snapshot\n");
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->base);
        parent::tearDown();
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
            ($item->isDir() && ! $item->isLink()) ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }

    public function test_dry_run_writes_nothing(): void
    {
        $exit = Artisan::call('slice:deploy', ['--base' => $this->base, '--json' => true]);
        $payload = json_decode(Artisan::output(), true);
        $this->assertSame(0, $exit, Artisan::output());
        $this->assertTrue($payload['dry_run']);
        $this->assertTrue($payload['success']);
        $this->assertFileDoesNotExist($this->root.'/current.json');
    }

    public function test_deploy_drill_rollback_and_tamper_refusal(): void
    {
        $exit = Artisan::call('slice:deploy', ['--base' => $this->base, '--yes' => true, '--json' => true]);
        $first = json_decode(Artisan::output(), true);
        $this->assertSame(0, $exit, Artisan::output());
        $this->assertTrue($first['success']);
        $this->assertTrue($first['drill']['ok']);
        // .env is never snapshotted.
        $this->assertFileDoesNotExist($this->root.'/releases/'.$first['release'].'/files/.env');

        // Second deploy after a lock change, then rollback.
        file_put_contents($this->base.'/composer.lock', '{"packages":[{"name":"acme/pkg"}]}');
        Artisan::call('slice:deploy', ['--base' => $this->base, '--yes' => true, '--json' => true]);
        $second = json_decode(Artisan::output(), true);
        $this->assertTrue($second['success']);
        $this->assertSame($first['release'], $second['previous']);

        $exit = Artisan::call('slice:deploy', ['--base' => $this->base, '--rollback' => true, '--json' => true]);
        $rolled = json_decode(Artisan::output(), true);
        $this->assertSame(0, $exit);
        $this->assertSame($first['release'], $rolled['current_release']);

        // Tamper with the now-current release: drill must fail.
        file_put_contents($this->root.'/releases/'.$first['release'].'/files/composer.lock', 'tampered');
        $exit = Artisan::call('slice:deploy', ['--base' => $this->base, '--restore-drill' => true, '--json' => true]);
        $drill = json_decode(Artisan::output(), true);
        $this->assertSame(1, $exit);
        $this->assertFalse($drill['success']);
    }

    public function test_non_local_target_refused_with_coded_error(): void
    {
        $exit = Artisan::call('slice:deploy', ['--target' => 'production', '--yes' => true, '--json' => true]);
        $payload = json_decode(Artisan::output(), true);
        $this->assertSame(1, $exit);
        $this->assertSame('E_TARGET_UNSUPPORTED', $payload['error']['code']);
    }

    public function test_preflight_blocks_missing_lock(): void
    {
        unlink($this->base.'/composer.lock');
        $manager = new DeployManager($this->base, $this->root);
        $result = $manager->deploy();
        $this->assertFalse($result['success']);
        $this->assertSame('preflight', $result['stage']);
    }
}
