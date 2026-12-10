<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Feature\Core;

use Illuminate\Support\Facades\Route;
use LaraSlice\Core\Discovery\SliceManager;
use LaraSlice\Support\EnvironmentDrift;
use LaraSlice\Support\OperateProjector;
use LaraSlice\Support\ReleaseStatusProvider;
use LaraSlice\Support\SystemMind;
use LaraSlice\Tests\TestCase;
use Symfony\Component\Yaml\Yaml;

final class Phase2PlanAndDriftTest extends TestCase
{
    private string $isolatedSlicesPath = '';

    private string $tempDir = '';

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $this->isolatedSlicesPath = sys_get_temp_dir().'/laraslice-phase2-plan-'.getmypid();
        $this->tempDir = sys_get_temp_dir().'/laraslice-phase2-drift-'.getmypid();
        $app['config']->set('laraslice.slices_path', $this->isolatedSlicesPath);
        $app['config']->set('laraslice.auth.mfa_enabled', false);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->removeMind();
        if (! is_dir($this->tempDir)) {
            mkdir($this->tempDir, 0777, true);
        }
    }

    protected function tearDown(): void
    {
        $this->removeMind();
        if ($this->isolatedSlicesPath !== '' && is_dir($this->isolatedSlicesPath)) {
            $this->app['files']->deleteDirectory($this->isolatedSlicesPath);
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

    public function test_legacy_plan_migration_assigns_ids_and_actor_rename_propagates_to_journeys(): void
    {
        SystemMind::applyBriefSeed([
            'purpose' => 'Run billing workflows smoothly.',
            'actors' => [
                ['name' => 'Accountant', 'kind' => 'internal', 'description' => 'Manages invoices'],
                ['name' => 'Customer', 'kind' => 'external', 'description' => 'Pays invoices'],
            ],
            'roles' => [
                'model' => 'role-clubs-with-user-overrides',
                'clubs' => [
                    ['name' => 'Billing Clerk', 'permissions' => ['invoices.view', 'invoices.create']],
                ],
            ],
            'journeys' => [
                [
                    'name' => 'Approve invoice',
                    'actor' => 'Accountant',
                    'steps' => ['Open Invoices', 'Approve ledger entry'],
                    'outcome' => 'Invoice posted',
                ],
            ],
            'success_metrics' => [
                ['name' => 'Time to settle', 'target' => '< 24h'],
            ],
        ], 'BillingApp');

        $user = $this->makeSuperAdmin();

        // 1. Migrate legacy pipe/nameless YAML to ID-backed structured records
        $migrateResp = $this->actingAs($user)->postJson('/laraslice/studio/plan/migrate');
        $migrateResp->assertOk()->assertJsonPath('migrated', true);
        $structured = $migrateResp->json('structured');

        $actorId = $structured['actors'][0]['id'] ?? '';
        $this->assertNotSame('', $actorId);
        $this->assertSame($actorId, $structured['journeys'][0]['actor_id'] ?? null);
        $this->assertSame('Accountant', $structured['journeys'][0]['actor'] ?? null);

        // 2. Rename actor while leaving journey actor text stale — ID binding propagates rename
        $structured['actors'][0]['name'] = 'Senior Controller';
        $saveResp = $this->actingAs($user)->postJson('/laraslice/studio/plan/save', [
            'structured' => $structured,
        ]);
        $saveResp->assertOk()->assertJsonPath('saved', true);

        $reloaded = SystemMind::load();
        $this->assertSame('structured/v2', $reloaded['plan_schema'] ?? null);
        $this->assertSame($actorId, $reloaded['journeys'][0]['actor_id'] ?? null);
        $this->assertSame('Senior Controller', $reloaded['journeys'][0]['actor'] ?? null);

        // 3. Plan panel renders structured IDs and raw compatibility textarea
        $panelResp = $this->actingAs($user)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('/laraslice/studio/panel/plan');
        $panelResp->assertOk();
        $html = (string) $panelResp->getContent();
        $this->assertStringContainsString('Senior Controller', $html);
        $this->assertStringContainsString('Import / Edit Raw DSL', $html);
        $this->assertStringContainsString($actorId, $html);
    }

    public function test_environment_drift_and_d15_release_status_and_operate_projections(): void
    {
        mkdir($this->isolatedSlicesPath.'/Invoices', 0777, true);
        file_put_contents($this->isolatedSlicesPath.'/Invoices/slice.yaml', Yaml::dump([
            'name' => 'Invoices',
            'handle' => 'invoices',
            'version' => '2.0.0',
            'active' => true,
            'multitenant' => true,
            'fields' => [
                'amount' => ['name' => 'amount', 'type' => 'decimal'],
                'currency' => ['name' => 'currency', 'type' => 'string'],
            ],
            'ui' => [
                'dashboard' => [
                    'widgets' => [['handle' => 'open_count', 'label' => 'Open Invoices', 'aggregate' => 'count']],
                ],
            ],
        ], 6, 2));

        $manager = app(SliceManager::class);
        $manager->discover(true);

        // Production snapshot file with an older version & a field present in prod but dropped locally
        $targetSnapPath = $this->tempDir.'/prod-snapshot.json';
        file_put_contents($targetSnapPath, json_encode([
            'slices' => [
                [
                    'name' => 'Invoices',
                    'handle' => 'invoices',
                    'version' => '1.0.0',
                    'multitenant' => true,
                    'fields' => [
                        'amount' => ['type' => 'integer'],
                        'legacy_note' => ['type' => 'string'],
                    ],
                ],
                [
                    'name' => 'LegacyExport',
                    'handle' => 'legacyexport',
                    'version' => '1.0.0',
                    'fields' => [],
                ],
            ],
        ]));

        // Configure read-only CI status JSON (D15)
        $ciPath = $this->tempDir.'/ci-status.json';
        file_put_contents($ciPath, json_encode([
            'pr' => [
                'number' => 412,
                'title' => 'feat(billing): v2 multi-currency invoices',
                'branch' => 'feat/billing-v2',
                'base_branch' => 'main',
                'approvals' => 2,
                'reviewers' => ['alice', 'bob'],
            ],
            'checks' => [
                ['name' => 'phpunit', 'status' => 'passed', 'required' => true],
                ['name' => 'conformance', 'status' => 'passed', 'required' => true],
            ],
            'pipeline' => ['status' => 'passed', 'summary' => 'All CI gates passed.'],
        ]));
        config()->set('laraslice.studio.ci_status_path', $ciPath);

        $user = $this->makeSuperAdmin();

        // 1. Read-only env drift endpoint
        $driftResp = $this->actingAs($user)->getJson('/laraslice/studio/operate/drift?target_path='.urlencode($targetSnapPath));
        $driftResp->assertOk()
            ->assertJsonPath('read_only', true)
            ->assertJsonPath('configured', true)
            ->assertJsonPath('report.has_drift', true);
        $report = $driftResp->json('report');
        $this->assertSame(1, $report['summary']['modified']);
        $this->assertSame(1, $report['summary']['missing_in_source']);
        $this->assertGreaterThanOrEqual(2, $report['summary']['breaking']);

        // Rejects path traversal outside allowed locations
        $this->actingAs($user)->getJson('/laraslice/studio/operate/drift?target_path=../../etc/passwd')->assertOk()->assertJsonPath('configured', false);

        // 2. D15 Read-only PR approvals & CI checks endpoint + NO promote/deploy write routes in Studio
        $releaseResp = $this->actingAs($user)->getJson('/laraslice/studio/operate/release-status');
        $releaseResp->assertOk()
            ->assertJsonPath('read_only', true)
            ->assertJsonPath('promotion_allowed_in_studio', false)
            ->assertJsonPath('promotion_mechanism', 'git_and_ci_only')
            ->assertJsonPath('pr.number', 412)
            ->assertJsonPath('ready_for_ci_merge', true);

        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            $uri = (string) $route->uri();
            if (str_starts_with($uri, 'laraslice/studio')) {
                $this->assertStringNotContainsString('promote', $uri, "Studio route violates D15: {$uri}");
                $this->assertStringNotContainsString('deploy', $uri, "Studio route violates D15: {$uri}");
                $this->assertStringNotContainsString('promote', $name, "Studio route name violates D15: {$name}");
            }
        }

        // 3. Operate panel renders read-only CI status, env drift, and contract projections (Jobs/Logs/Analytics)
        $projections = OperateProjector::projectAll($manager);
        $this->assertSame(OperateProjector::PROJECTION_SPEC, $projections['spec']);
        $this->assertArrayHasKey('jobs', $projections);
        $this->assertArrayHasKey('logs', $projections);
        $this->assertArrayHasKey('analytics', $projections);

        $operateResp = $this->actingAs($user)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('/laraslice/studio/panel/operate');
        $operateResp->assertOk();
        $html = (string) $operateResp->getContent();
        $this->assertStringContainsString('Studio never promotes or deploys', $html);
        $this->assertStringContainsString('Contract-derived projections', $html);
        $this->assertStringContainsString('Open Invoices', $html);
    }
}
