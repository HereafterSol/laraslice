<?php

namespace LaraSlice\Tests\Feature\Core;

use Illuminate\Support\Facades\Artisan;
use LaraSlice\Support\LocalDirDeployTransport;
use LaraSlice\Support\ServerDeployManager;
use LaraSlice\Support\SshDeployTransport;
use LaraSlice\Tests\TestCase;

/**
 * Round 3 Item 4: slice:deploy server target, proven against a
 * local fake server directory (--target=local-dir) — the same
 * scripts + rsync the SSH transport runs. NO real server is
 * touched and no credentials exist in this test. The SSH
 * transport itself is asserted at argv level only.
 */
class SliceDeployServerTest extends TestCase
{
    private string $base;

    private string $remote;

    protected function setUp(): void
    {
        parent::setUp();
        $this->base = sys_get_temp_dir().'/slice-deploy-app-'.bin2hex(random_bytes(4));
        $this->remote = sys_get_temp_dir().'/slice-deploy-server-'.bin2hex(random_bytes(4));
        mkdir($this->base, 0775, true);
        file_put_contents($this->base.'/composer.json', '{"name":"acme/app"}');
        file_put_contents($this->base.'/composer.lock', '{"packages":[]}');
        file_put_contents($this->base.'/artisan', "#!/usr/bin/env php\n");
        file_put_contents($this->base.'/.env', "APP_KEY=secret-must-never-snapshot\n");
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->base);
        $this->removeTree($this->remote);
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

    /** @param array<string, mixed> $extra */
    private function callDeploy(array $extra): array
    {
        $exit = Artisan::call('slice:deploy', array_merge([
            '--target' => 'local-dir',
            '--base' => $this->base,
            '--remote-path' => $this->remote,
            '--json' => true,
        ], $extra));

        return [$exit, json_decode(Artisan::output(), true), Artisan::output()];
    }

    public function test_dry_run_writes_nothing_on_either_side(): void
    {
        [$exit, $payload, $raw] = $this->callDeploy([]);
        $this->assertSame(0, $exit, $raw);
        $this->assertTrue($payload['dry_run']);
        $this->assertTrue($payload['success']);
        $this->assertSame('local-dir', $payload['plan']['target']);
        $this->assertNotEmpty($payload['transfer_preview']['snapshot_changes']);
        // Nothing written: no remote root, no local snapshot root.
        $this->assertDirectoryDoesNotExist($this->remote);
        $this->assertDirectoryDoesNotExist($this->base.'/.slice-deploy');
    }

    public function test_deploy_drill_rollback_and_tamper_refusal_on_fake_server(): void
    {
        [$exit, $first, $raw] = $this->callDeploy(['--yes' => true]);
        $this->assertSame(0, $exit, $raw);
        $this->assertTrue($first['success']);
        $this->assertTrue($first['drill']['ok']);
        $this->assertNull($first['previous']);
        // Remote state mirrors local layout; .env never transferred.
        $this->assertFileExists($this->remote.'/current.json');
        $this->assertFileExists($this->remote.'/releases/'.$first['release'].'/manifest.json');
        $this->assertFileExists($this->remote.'/releases/'.$first['release'].'/files.sha256');
        $this->assertFileDoesNotExist($this->remote.'/releases/'.$first['release'].'/files/.env');
        $this->assertSame($first['release'],
            json_decode(file_get_contents($this->remote.'/current.json'), true)['release']);
        $this->assertTrue(is_link($this->remote.'/current'));

        // Second deploy after a lock change, then remote rollback.
        file_put_contents($this->base.'/composer.lock', '{"packages":[{"name":"acme/pkg"}]}');
        [, $second] = $this->callDeploy(['--yes' => true]);
        $this->assertTrue($second['success']);
        $this->assertSame($first['release'], $second['previous']);

        [$exit, $rolled] = $this->callDeploy(['--rollback' => true]);
        $this->assertSame(0, $exit);
        $this->assertSame($first['release'], $rolled['current_release']);
        $this->assertSame($second['release'], $rolled['rolled_back_from']);

        // Drill passes on the rolled-back release…
        [$exit, $drill] = $this->callDeploy(['--restore-drill' => true]);
        $this->assertSame(0, $exit);
        $this->assertTrue($drill['success']);

        // …and fails after tampering with the remote release.
        file_put_contents(
            $this->remote.'/releases/'.$first['release'].'/files/composer.lock', 'tampered');
        [$exit, $drill] = $this->callDeploy(['--restore-drill' => true]);
        $this->assertSame(1, $exit);
        $this->assertFalse($drill['success']);

        // Rollback onto a tampered release is refused, coded.
        [, $third] = $this->callDeploy(['--yes' => true]);
        $this->assertTrue($third['success']);
        [$exit, $refused] = $this->callDeploy(['--rollback' => true]);
        $this->assertSame(1, $exit);
        $this->assertSame('E_RELEASE_TAMPERED', $refused['error']['code']);
    }

    public function test_server_target_config_is_validated_without_touching_network(): void
    {
        // Missing host: coded refusal before any ssh attempt.
        $exit = Artisan::call('slice:deploy', [
            '--target' => 'server', '--remote-path' => '/srv/app',
            '--yes' => true, '--json' => true,
        ]);
        $payload = json_decode(Artisan::output(), true);
        $this->assertSame(1, $exit);
        $this->assertSame('E_TARGET_CONFIG', $payload['error']['code']);

        // Unsafe remote path (injection-shaped): coded refusal.
        $exit = Artisan::call('slice:deploy', [
            '--target' => 'server', '--host' => 'deploy@example.com',
            '--remote-path' => '/srv/app; rm -rf /',
            '--yes' => true, '--json' => true,
        ]);
        $payload = json_decode(Artisan::output(), true);
        $this->assertSame(1, $exit);
        $this->assertSame('E_TARGET_CONFIG', $payload['error']['code']);

        $this->assertFalse(ServerDeployManager::isSafeRemoteRoot('/'));
        $this->assertFalse(ServerDeployManager::isSafeRemoteRoot('/srv/../etc'));
        $this->assertTrue(ServerDeployManager::isSafeRemoteRoot('/srv/app'));
        $this->assertFalse(ServerDeployManager::isSafeHost('-oProxyCommand=evil'));
        $this->assertTrue(ServerDeployManager::isSafeHost('deploy@example.com'));
    }

    public function test_ssh_transport_argv_is_batchmode_and_quoted(): void
    {
        $transport = new SshDeployTransport('deploy@example.com', 2222, '/home/x/.ssh/id_ed25519');
        $argv = $transport->scriptArgv(['/srv/app', 'rel-1']);
        $this->assertSame('ssh', $argv[0]);
        $this->assertContains('BatchMode=yes', $argv);
        $this->assertContains('2222', $argv);
        $this->assertContains('/home/x/.ssh/id_ed25519', $argv);
        $this->assertSame("sh -s -- '/srv/app' 'rel-1'", end($argv));

        $rsync = $transport->transferArgv('/tmp/release', '/srv/app/releases/.tmp-rel-1', dryRun: true);
        $this->assertSame('rsync', $rsync[0]);
        $this->assertContains('--dry-run', $rsync);
        $this->assertSame('deploy@example.com:/srv/app/releases/.tmp-rel-1/', end($rsync));
        $joined = implode(' ', $rsync);
        $this->assertStringContainsString('BatchMode=yes', $joined);
        $this->assertStringNotContainsString('password', strtolower($joined));
    }

    public function test_manager_against_local_dir_transport_directly(): void
    {
        $manager = new ServerDeployManager(
            $this->base, $this->base.'/.slice-deploy', $this->remote,
            new LocalDirDeployTransport);
        $dry = $manager->dryRun();
        $this->assertTrue($dry['success']);
        $this->assertDirectoryDoesNotExist($this->remote);

        $result = $manager->deploy(keep: 2);
        $this->assertTrue($result['success']);
        $this->assertSame('local-dir', $result['target']);

        $rollback = $manager->rollback();
        $this->assertFalse($rollback['success']);
        $this->assertSame('E_NO_PREVIOUS_RELEASE', $rollback['error']['code']);
    }
}
