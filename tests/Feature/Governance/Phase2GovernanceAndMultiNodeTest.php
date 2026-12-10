<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Feature\Governance;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use LaraSlice\Core\Audit\AuditChain;
use LaraSlice\Core\Audit\AuditLogger;
use LaraSlice\Core\Governance\MarketplaceGate;
use LaraSlice\Core\Governance\RestoreDrillService;
use LaraSlice\Core\Tenancy\ConnectionTenantEnforcer;
use LaraSlice\Slices\FileMedia\Services\MediaService;
use LaraSlice\Slices\QueuesJobs\Services\DatabaseOutboxService;
use LaraSlice\Slices\QueuesJobs\Services\WorkerLeaseService;
use LaraSlice\Support\AgentGuide;
use LaraSlice\Support\SliceCatalogIndex;
use LaraSlice\Support\SystemMind;
use LaraSlice\Tests\TestCase;

final class Phase2GovernanceAndMultiNodeTest extends TestCase
{
    private string $tempDir = '';

    private string $isolatedSlicesPath = '';

    private bool $agentsExisted = false;

    private bool $claudeExisted = false;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $this->tempDir = sys_get_temp_dir().'/laraslice-phase2-gov-'.getmypid();
        $this->isolatedSlicesPath = $this->tempDir.'/slices';
        $app['config']->set('laraslice.slices_path', $this->isolatedSlicesPath);
        $app['config']->set('laraslice.auth.mfa_enabled', false);
        $app['config']->set('laraslice.queues.enabled', true);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->agentsExisted = File::exists(base_path('AGENTS.md'));
        $this->claudeExisted = File::exists(base_path('CLAUDE.md'));
        if (! is_dir($this->isolatedSlicesPath)) {
            mkdir($this->isolatedSlicesPath, 0777, true);
        }
        $this->removeMind();
    }

    protected function tearDown(): void
    {
        $this->removeMind();
        if (! $this->agentsExisted && File::exists(base_path('AGENTS.md'))) {
            @unlink(base_path('AGENTS.md'));
        }
        if (! $this->claudeExisted && File::exists(base_path('CLAUDE.md'))) {
            @unlink(base_path('CLAUDE.md'));
        }
        if ($this->tempDir !== '' && is_dir($this->tempDir)) {
            $this->app['files']->deleteDirectory($this->tempDir);
        }
        parent::tearDown();
    }

    private function removeMind(): void
    {
        foreach ([SystemMind::path(), SystemMind::defaultPath()] as $path) {
            if ($path !== null && is_file($path)) {
                @unlink($path);
            }
        }
    }

    private function buildCandidateBundle(string $dir, array $files, array $manifestOverrides = [], string $keyId = 'pub-1', string $secret = 'top-secret'): string
    {
        if (is_dir($dir)) {
            $this->app['files']->deleteDirectory($dir);
        }
        mkdir($dir, 0777, true);

        foreach ($files as $rel => $content) {
            $full = $dir.'/'.$rel;
            if (! is_dir(dirname($full))) {
                mkdir(dirname($full), 0777, true);
            }
            file_put_contents($full, $content);
        }

        $digest = MarketplaceGate::computeDirectoryDigest($dir, ['marketplace-bundle.json']);
        $name = (string) ($manifestOverrides['name'] ?? 'CustomAddon');
        $version = (string) ($manifestOverrides['version'] ?? '1.0.0');
        $sig = hash_hmac('sha256', $name.'@'.$version.'|'.$digest, $secret);

        $manifest = array_replace_recursive([
            'name' => $name,
            'version' => $version,
            'digest_sha256' => $digest,
            'signature' => [
                'key_id' => $keyId,
                'algorithm' => 'hmac-sha256',
                'signature' => $sig,
            ],
            'capabilities' => [
                'network' => false,
                'raw_sql' => false,
                'migrations' => false,
                'file_writes' => false,
            ],
            'routes' => ['/custom-addon'],
        ], $manifestOverrides);

        file_put_contents($dir.'/marketplace-bundle.json', json_encode($manifest, JSON_PRETTY_PRINT));

        return $dir;
    }

    public function test_marketplace_stays_closed_and_pre_opening_gates_enforce_security(): void
    {
        // D18: Zero remote marketplace install/open HTTP endpoints exist
        foreach (Route::getRoutes() as $route) {
            $uri = strtolower((string) $route->uri());
            $this->assertStringNotContainsString('marketplace/install', $uri);
            $this->assertStringNotContainsString('marketplace/publish', $uri);
        }

        // 1. Valid bundle passes all 5 gates while marketplace_status remains 'closed'
        $cleanDir = $this->buildCandidateBundle($this->tempDir.'/bundle-clean', [
            'slice.yaml' => "name: CustomAddon\nversion: 1.0.0\n",
            'Services/AddonService.php' => "<?php\nclass AddonService { public function ok(): bool { return true; } }\n",
        ]);
        $ok = MarketplaceGate::evaluate($cleanDir, ['trusted_keys' => ['pub-1' => 'top-secret']]);
        $this->assertSame('closed', $ok['marketplace_status']);
        $this->assertTrue($ok['allowed']);
        $this->assertTrue($ok['preview']['dry_run']);

        // 2. CLI parity passes exit 0
        $this->artisan('slice:marketplace-gate', [
            'bundle' => $cleanDir,
            '--key-id' => 'pub-1',
            '--secret' => 'top-secret',
            '--format' => 'json',
        ])->expectsOutputToContain('"marketplace_status":"closed"')->assertExitCode(0);

        // 3. Undeclared network capability + dangerous exec rejected
        $badDir = $this->buildCandidateBundle($this->tempDir.'/bundle-evil', [
            'Services/Evil.php' => "<?php\nHttp::get('https://exfil.invalid');\nshell_exec('whoami');\n",
        ]);
        $fail = MarketplaceGate::evaluate($badDir, ['trusted_keys' => ['pub-1' => 'top-secret']]);
        $this->assertFalse($fail['allowed']);
        $codes = array_column($fail['issues'], 'code');
        $this->assertContains('gate.forbidden_runtime_api', $codes);
        $this->assertContains('gate.undeclared_capability', $codes);

        // 4. Revoked key blocked fail-closed
        $revoked = MarketplaceGate::evaluate($cleanDir, [
            'trusted_keys' => ['pub-1' => 'top-secret'],
            'revocation_list' => ['revoked_key_ids' => ['pub-1'], 'revoked_packages' => []],
        ]);
        $this->assertFalse($revoked['allowed']);
        $this->assertSame('revoked', $revoked['gates']['revocation'] ? 'ok' : 'revoked');

        // 5. Sandbox collision detected before install
        $collision = MarketplaceGate::evaluate($cleanDir, [
            'trusted_keys' => ['pub-1' => 'top-secret'],
            'installed_slices' => ['CustomAddon'],
        ]);
        $this->assertFalse($collision['allowed']);
    }

    public function test_studio_state_restore_drill_signing_key_loss_and_tamper_detection(): void
    {
        SystemMind::applyBriefSeed([
            'purpose' => 'Restore drill verification system.',
            'actors' => [['name' => 'Operator', 'kind' => 'internal', 'description' => 'Operates system']],
            'journeys' => [],
        ], 'RestoreApp');

        AuditLogger::record(['slice' => 'Billing', 'action' => 'invoice.created', 'entity_id' => '10']);
        AuditLogger::record(['slice' => 'Billing', 'action' => 'invoice.paid', 'entity_id' => '10']);

        $bundleFile = $this->tempDir.'/studio-backup.json';
        $this->artisan('slice:restore-drill', [
            '--export' => $bundleFile,
            '--key-id' => 'k1',
            '--secret' => 'rotate-secret-1',
            '--format' => 'json',
        ])->assertExitCode(0);
        $this->assertFileExists($bundleFile);

        $bundle = json_decode((string) file_get_contents($bundleFile), true);

        // Wipe clean environment before restore
        DB::table('laraslice_audit_logs')->delete();
        $this->removeMind();

        // 1. Restoring with trusted key succeeds & verifies hash chain
        $verified = RestoreDrillService::restoreAndVerify($bundle, [
            'trusted_keys' => ['k1' => 'rotate-secret-1'],
            'target_mind_path' => $this->tempDir.'/restored-system.yaml',
            'target_policy_path' => $this->tempDir.'/restored-policy.yaml',
            'target_drafts_dir' => $this->tempDir.'/restored-drafts',
            'target_approvals_path' => $this->tempDir.'/restored-approvals.json',
        ]);
        $this->assertTrue($verified['restored']);
        $this->assertTrue($verified['audit_chain_ok']);
        $this->assertSame('verified', $verified['signature_status']);
        $this->assertFalse($verified['degraded_trust']);

        // 2. Signing key-loss path: strict denies, allow_key_loss_recovery recovers with degraded_trust flag
        $denied = RestoreDrillService::restoreAndVerify($bundle, [
            'trusted_keys' => [],
            'allow_key_loss_recovery' => false,
        ]);
        $this->assertFalse($denied['restored']);
        $this->assertSame('key_missing', $denied['signature_status']);

        $recovered = RestoreDrillService::restoreAndVerify($bundle, [
            'trusted_keys' => [],
            'allow_key_loss_recovery' => true,
            'target_mind_path' => $this->tempDir.'/keyloss-system.yaml',
            'target_policy_path' => $this->tempDir.'/keyloss-policy.yaml',
            'target_drafts_dir' => $this->tempDir.'/keyloss-drafts',
            'target_approvals_path' => $this->tempDir.'/keyloss-approvals.json',
        ]);
        $this->assertTrue($recovered['restored']);
        $this->assertTrue($recovered['audit_chain_ok']);
        $this->assertTrue($recovered['degraded_trust']);

        // 3. Payload tampering is ALWAYS refused even under key-loss recovery
        $tampered = $bundle;
        $tampered['payload']['mind_yaml'] .= "\n# tampered\n";
        $tamperRes = RestoreDrillService::restoreAndVerify($tampered, [
            'trusted_keys' => [],
            'allow_key_loss_recovery' => true,
        ]);
        $this->assertFalse($tamperRes['restored']);
        $this->assertTrue($tamperRes['tamper_detected']);
    }

    public function test_two_node_d19_smoke_outbox_worker_leases_audit_lock_and_shared_disk(): void
    {
        // 1. Transactional DB Outbox with idempotency_key deduplication
        $o1 = DatabaseOutboxService::record('invoice.posted', 'App\\Jobs\\SendReceipt', ['id' => 99], 'idem-invoice-99', 'notifications');
        $o2 = DatabaseOutboxService::record('invoice.posted', 'App\\Jobs\\SendReceipt', ['id' => 99], 'idem-invoice-99', 'notifications');
        $this->assertFalse($o1['deduplicated']);
        $this->assertTrue($o2['deduplicated']);
        $this->assertSame($o1['id'], $o2['id']);

        $relay = DatabaseOutboxService::relayBatch(10);
        $this->assertSame(1, $relay['relayed']);

        // 2. Two independent worker nodes compete safely for the leased job (zero double claim)
        $claimA = WorkerLeaseService::claimNext('node-web-1', 'notifications', 60);
        $this->assertNotNull($claimA);
        $this->assertSame('node-web-1', $claimA['lease_owner']);

        $claimB = WorkerLeaseService::claimNext('node-web-2', 'notifications', 60);
        $this->assertNull($claimB, 'Node B must never double-claim active lease held by Node A');

        $this->assertTrue(WorkerLeaseService::heartbeat($claimA['lease_token'], 'node-web-1', 60));

        // 3. Simulate Node A crash (lease expired past TTL) -> Node B recovers lease and completes it
        DB::table(WorkerLeaseService::TABLE_LEASES)
            ->where('id', $claimA['id'])
            ->update(['lease_expires_at' => now()->subSeconds(10)]);

        $recoveredClaimB = WorkerLeaseService::claimNext('node-web-2', 'notifications', 60);
        $this->assertNotNull($recoveredClaimB);
        $this->assertSame('node-web-2', $recoveredClaimB['lease_owner']);
        $this->assertSame(2, $recoveredClaimB['attempts']);
        $this->assertTrue(WorkerLeaseService::complete($recoveredClaimB['lease_token'], 'node-web-2'));

        // 4. Cluster graceful drain blocks claims until resumed
        WorkerLeaseService::enqueue('drain-test-job', 'App\\Jobs\\DrainCheck', [], 'default');
        WorkerLeaseService::requestDrain('cluster', 'sec-admin');
        $this->assertNull(WorkerLeaseService::claimNext('node-web-2', 'default', 60));
        WorkerLeaseService::resume('cluster', 'sec-admin');
        $afterResume = WorkerLeaseService::claimNext('node-web-2', 'default', 60);
        $this->assertNotNull($afterResume);

        // 5. Multi-node audit hash chain remains unbroken across sequential/locked appends
        for ($i = 1; $i <= 5; $i++) {
            AuditLogger::record(['slice' => 'QueuesJobs', 'action' => 'worker.heartbeat', 'entity_id' => (string) $i]);
        }
        $chain = AuditChain::verify();
        $this->assertTrue($chain['ok']);

        // 6. FileMedia shared non-local disk (D19) & cross-node catalog cache invalidation
        $media = app(MediaService::class);
        config()->set('laraslice.media.disk', 's3');
        $this->assertSame('s3', $media->disk());
        config()->set('laraslice.media.disk', 'public');
        $this->assertSame('local', $media->disk());

        $vBefore = SliceCatalogIndex::version();
        SliceCatalogIndex::invalidate();
        $this->assertGreaterThan($vBefore, SliceCatalogIndex::version());
    }

    public function test_connection_level_tenancy_agents_md_and_slice_verify(): void
    {
        // 1. Driver tenancy evaluation + PostgreSQL RLS statements + fail-closed raw SQL guard
        $pgsql = ConnectionTenantEnforcer::evaluateDriver('pgsql');
        $this->assertTrue($pgsql['native_rls_supported']);
        $this->assertSame('app.tenant_id', $pgsql['session_variable']);

        $sqlite = ConnectionTenantEnforcer::evaluateDriver('sqlite');
        $this->assertFalse($sqlite['native_rls_supported']);

        $ddl = implode("\n", ConnectionTenantEnforcer::postgresRlsStatements('invoices', 'tenant_id'));
        $this->assertStringContainsString('ENABLE ROW LEVEL SECURITY', $ddl);
        $this->assertStringContainsString('FORCE ROW LEVEL SECURITY', $ddl);
        $this->assertStringContainsString("current_setting('app.tenant_id', true)", $ddl);

        $tables = [['slice' => 'Invoices', 'table' => 'invoices', 'tenant_key' => 'tenant_id']];
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('E_TENANT_REQUIRED');
        ConnectionTenantEnforcer::guardRawSql('SELECT * FROM invoices', $tables, null, false);
    }

    public function test_slice_make_ships_agents_md_and_slice_verify_passes(): void
    {
        if (File::exists(base_path('AGENTS.md'))) {
            @unlink(base_path('AGENTS.md'));
        }
        config()->set('laraslice.scaffold_agent_guide', true);

        $this->artisan('slice:make', [
            'name' => 'SmokeLedger',
            '--no-interaction' => true,
            '--format' => 'json',
        ])->assertExitCode(0);

        $this->assertFileExists(base_path('AGENTS.md'));
        $this->assertFileExists(base_path('CLAUDE.md'));
        $agents = (string) File::get(base_path('AGENTS.md'));
        $this->assertStringContainsString('php artisan slice:verify', $agents);

        $this->artisan('slice:verify', ['--format' => 'json'])
            ->expectsOutputToContain('"spec":"laraslice/verify/v1"')
            ->assertExitCode(0);
    }
}
