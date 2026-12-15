<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Feature\Core;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use LaraSlice\Core\Ai\WriteApprovalStore;
use LaraSlice\Core\Discovery\SliceManager;
use LaraSlice\Generator\SliceGenerator;
use LaraSlice\Generator\SliceName;
use LaraSlice\Tests\TestCase;
use LaraSlice\Wizard\StudioActionLog;
use LaraSlice\Wizard\StudioPermissions;

/**
 * Phase 0 safety posture (items 6, 13–17):
 * enforced-mode wildcard removal, project freeze, role skeleton,
 * production-DSN guard, environment allowlist, and the CLI
 * JSON / non-TTY discipline (Track B).
 */
final class StudioPhase0SafetyTest extends TestCase
{
    public function test_role_skeleton_has_no_promote_role(): void
    {
        $this->assertSame('studio.create', StudioPermissions::rolePermission('generate'));
        $this->assertSame('studio.access', StudioPermissions::rolePermission('view'));
        $this->assertNull(StudioPermissions::rolePermission('promote'), 'Decision 15: Promote is not a Studio role');
    }

    public function test_approve_capability_is_human_only_and_agents_cannot_approve(): void
    {
        // Decisions 13/16, closed by the fix pass: `studio.approve`
        // now exists as the HUMAN out-of-band approver role (Studio
        // UI / CLI channels only). Agents still have no path to it:
        // there is no MCP approval tool, and WriteApprovalStore
        // refuses `agent:*` approvers and self-approval outright.
        $this->assertSame('studio.approve', StudioPermissions::rolePermission('approve'));
        $roles = (array) config('laraslice.studio.roles', []);
        $this->assertArrayNotHasKey('promote', $roles);

        $store = new WriteApprovalStore;
        $proposal = $store->create('seed_slice', ['slice' => 'Ledger'], 'agent:mcp-stdio', false, 300);
        $this->assertSame(
            'Agent principals can never approve a write proposal.',
            $store->decide($proposal['id'], 'agent:mcp-stdio', true)
        );
        $selfProposal = $store->create('seed_slice', ['slice' => 'Ledger'], 'user:5', false, 300);
        $this->assertSame(
            'The proposer cannot approve their own proposal (separation of duties).',
            $store->decide($selfProposal['id'], 'user:5', true)
        );
        $this->assertNull($store->decide($proposal['id'], 'cli:human', true));
        $this->assertSame('approved', $store->find($proposal['id'])['status']);
    }

    public function test_wildcard_satisfies_gate_until_enforced_mode(): void
    {
        $user = $this->makeUserWithPermissions(['studio.*']);
        $this->assertTrue(StudioPermissions::allows($user, 'studio.create'));

        config(['laraslice.studio.enforced' => true]);
        $this->assertFalse(StudioPermissions::allows($user, 'studio.create'), 'enforced mode: literal studio.* must not satisfy gates');

        $named = $this->makeUserWithPermissions(['studio.create']);
        $this->assertTrue(StudioPermissions::allows($named, 'studio.create'), 'named permission still satisfies in enforced mode');
    }

    public function test_freeze_refuses_studio_writes(): void
    {
        config(['laraslice.studio.frozen' => true]);
        $this->assertTrue(StudioPermissions::frozen());

        $response = $this->actingAs($this->makeSuperAdmin())
            ->withSession(['mfa_verified_at' => now()->timestamp])
            ->postJson('/laraslice/wizard/generate', ['projectName' => 'FrozenProbe']);
        $response->assertForbidden();
    }

    public function test_production_dsn_guard_detects_declared_production_host(): void
    {
        config(['laraslice.studio.production_hosts' => ['db.prod.internal']]);
        config(['database.connections.testing.host' => 'db.prod.internal']);
        $this->assertTrue(StudioPermissions::productionDsnMatches());

        config(['database.connections.testing.host' => '127.0.0.1']);
        $this->assertFalse(StudioPermissions::productionDsnMatches());
    }

    public function test_environment_allowlist(): void
    {
        $this->assertTrue(StudioPermissions::environmentAllowed(), 'testing is in the default allowlist');
        config(['laraslice.wizard.allowed_environments' => ['local']]);
        $this->assertFalse(StudioPermissions::environmentAllowed());
    }

    public function test_cli_list_json_is_parseable_and_exclusive(): void
    {
        $this->artisan('slice:list', ['--format' => 'json'])
            ->expectsOutputToContain('"success":true')
            ->assertExitCode(0);
    }

    public function test_cli_field_non_interactive_missing_field_is_a_coded_error(): void
    {
        $this->artisan('slice:field', ['slice' => 'Whatever', '--format' => 'json'])
            ->expectsOutputToContain('E_INPUT_REQUIRED')
            ->assertExitCode(1);
    }

    public function test_generate_lock_refuses_a_second_generate_with_409(): void
    {
        $lock = Cache::lock('laraslice:studio:generate', 180);
        $this->assertTrue($lock->acquire());

        try {
            $this->actingAs($this->makeSuperAdmin())
                ->withSession(['mfa_verified_at' => now()->timestamp])
                ->postJson('/laraslice/wizard/generate', ['projectName' => 'RaceProbe'])
                ->assertStatus(409)
                ->assertJsonPath('success', false);
        } finally {
            $lock->release();
        }
    }

    public function test_stale_write_is_rejected_and_the_manifest_is_untouched(): void
    {
        $sliceDir = (new SliceGenerator((string) config('laraslice.slices_path')))->generate('StaleProbe', [
            ['name' => 'title', 'type' => 'string'],
        ]);
        $manifest = $sliceDir.'/slice.yaml';
        $before = (string) file_get_contents($manifest);
        // Same-process generation: refresh the registry so the
        // endpoint sees the slice (a real request discovers at
        // boot). Established pattern in this suite.
        app(SliceManager::class)->discover(true);

        $this->actingAs($this->makeSuperAdmin())
            ->withSession(['mfa_verified_at' => now()->timestamp])
            ->postJson('/laraslice/wizard/add-field', [
                'slice' => 'StaleProbe',
                'field' => 'extra_note',
                'type' => 'string',
                'expected_manifest_hash' => str_repeat('0', 64),
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'The slice \'StaleProbe\' changed since you loaded it (stale copy). Reload the slice and re-apply your edit.');

        $this->assertSame($before, (string) file_get_contents($manifest));
    }

    public function test_generate_writes_an_action_log_entry_with_hashes_and_actor(): void
    {
        $admin = $this->makeSuperAdmin();
        $logPath = StudioActionLog::path();
        $offset = is_file($logPath) ? (int) filesize($logPath) : 0;

        $response = $this->actingAs($admin)
            ->withSession(['mfa_verified_at' => now()->timestamp])
            ->postJson('/laraslice/wizard/generate', [
                'projectName' => 'LogProbe',
                'fields' => [['name' => 'title', 'type' => 'string']],
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $sliceDir = (string) $response->json('path');
        $appended = substr((string) file_get_contents($logPath), $offset);
        $entries = array_values(array_filter(array_map(
            fn ($line) => json_decode(trim($line), true),
            explode("\n", trim($appended))
        )));
        $entry = collect($entries)->firstWhere('action', 'generate');

        $this->assertNotNull($entry, 'generate must append a Studio action-log entry');
        $this->assertSame('LogProbe', $entry['target']);
        $this->assertSame($admin->id, $entry['actor']);
        $this->assertNull($entry['before_hash']);
        $this->assertSame(hash_file('sha256', $sliceDir.'/slice.yaml'), $entry['after_hash']);
    }

    public function test_generate_with_run_migration_runs_only_the_new_slices_migrations(): void
    {
        // Unique names per run: the Testbench database persists
        // across processes, so fixed probe tables could already
        // exist from an earlier run and poison the assertions.
        $tag = ucfirst(substr(str_shuffle('abcdefghjkmnpqrstuvwxyz'), 0, 6));
        $legacyName = 'Legacy Probe '.$tag;
        $freshName = 'Fresh Probe '.$tag;
        $legacyTable = SliceName::tableName($legacyName);
        $freshTable = SliceName::tableName($freshName);

        (new SliceGenerator((string) config('laraslice.slices_path')))->generate($legacyName, [
            ['name' => 'title', 'type' => 'string'],
        ]);
        $this->assertFalse(Schema::hasTable($legacyTable));

        $this->actingAs($this->makeSuperAdmin())
            ->withSession(['mfa_verified_at' => now()->timestamp])
            ->postJson('/laraslice/wizard/generate', [
                'projectName' => $freshName,
                'fields' => [['name' => 'title', 'type' => 'string']],
                'runMigration' => true,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('migrated', true);

        $this->assertTrue(Schema::hasTable($freshTable), 'the generated slice migration must run');
        $this->assertFalse(Schema::hasTable($legacyTable), 'generate must not run other slices pending migrations');
    }
}
