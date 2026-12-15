<?php

namespace LaraSlice\Tests\Feature\Ai;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LaraSlice\Blueprint\ApplyJournal;
use LaraSlice\Core\Ai\DeclarationTools;
use LaraSlice\Core\Ai\McpServer;
use LaraSlice\Core\Ai\WriteApprovalStore;
use LaraSlice\Tests\TestCase;

/**
 * WS3 (debt L9): MCP declaration loop —
 * validate/draft/diff/plan read-only; apply hash-pinned +
 * two-phase approved + journalled + audited; undo reverses
 * the last apply. Nothing here migrates a database.
 */
class DeclarationToolsMcpTest extends TestCase
{
    private string $journalPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->journalPath = sys_get_temp_dir().'/laraslice-apply-journal-'.bin2hex(random_bytes(6)).'.json';
        config(['laraslice.ai.apply_journal_path' => $this->journalPath]);
    }

    protected function tearDown(): void
    {
        @unlink($this->journalPath);
        parent::tearDown();
    }

    private function tool(string $tool, array $args): mixed
    {
        return app(McpServer::class)->callTool($tool, $args);
    }

    private function approve(string $proposalId): void
    {
        $problem = app(WriteApprovalStore::class)->decide($proposalId, 'cli:test-approver', true);
        $this->assertNull($problem);
    }

    private function draftBlueprint(): array
    {
        $draft = $this->tool('declaration_draft', ['name' => 'Reading Log', 'fields' => 'title:string,pages:integer']);
        $this->assertTrue($draft['success'], json_encode($draft));

        return $draft['blueprint'];
    }

    public function test_tools_list_includes_declaration_loop(): void
    {
        $rpc = app(McpServer::class)->handleRpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']);
        $names = array_column($rpc['result']['tools'], 'name');
        foreach (['declaration_validate', 'declaration_draft', 'declaration_diff', 'declaration_plan', 'declaration_apply', 'declaration_undo'] as $tool) {
            $this->assertContains($tool, $names);
        }
        $this->assertCount(19, $names);
    }

    public function test_validate_draft_diff_plan_are_read_only(): void
    {
        $blueprint = $this->draftBlueprint();

        $valid = $this->tool('declaration_validate', ['blueprint' => $blueprint]);
        $this->assertTrue($valid['valid']);
        $this->assertSame('reading_log', $valid['handle']);

        $invalid = $this->tool('declaration_validate', ['blueprint' => ['name' => 'Broken']]);
        $this->assertFalse($invalid['valid']);
        $this->assertNotEmpty($invalid['issues']);

        $diff = $this->tool('declaration_diff', ['blueprint' => $blueprint]);
        $this->assertTrue($diff['changed']);
        $this->assertFalse($diff['existing']);
        $this->assertSame('model_added', $diff['entries'][0]['kind']);

        $plan = $this->tool('declaration_plan', ['blueprint' => $blueprint]);
        $this->assertTrue($plan['success']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $plan['plan_hash']);
        $this->assertFalse($plan['plan']['conflict']);
        // Read-only proof: nothing was created.
        $this->assertDirectoryDoesNotExist($plan['plan']['target']);
    }

    public function test_apply_requires_approval_and_exact_plan_hash_then_undo_reverses_it(): void
    {
        $blueprint = $this->draftBlueprint();
        $plan = $this->tool('declaration_plan', ['blueprint' => $blueprint]);
        $args = ['blueprint' => $blueprint, 'plan_hash' => $plan['plan_hash']];

        // Phase 1: proposal only, nothing executed.
        $proposal = $this->tool('declaration_apply', $args);
        $this->assertSame('requires_confirmation', $proposal['status']);
        $this->assertDirectoryDoesNotExist($plan['plan']['target']);
        $proposalId = $proposal['proposal']['id'];

        // Unapproved repeat still executes nothing.
        $refused = $this->tool('declaration_apply', $args + ['proposal_id' => $proposalId]);
        $this->assertFalse($refused['success']);
        $this->assertDirectoryDoesNotExist($plan['plan']['target']);

        // Out-of-band approval by a different principal, then execute.
        $this->approve($proposalId);
        $applied = $this->tool('declaration_apply', $args + ['proposal_id' => $proposalId]);
        $this->assertTrue($applied['success'], json_encode($applied));
        $this->assertDirectoryExists($applied['target']);
        $this->assertFileExists($applied['target'].'/slice.yaml');
        $this->assertFalse($applied['migrated']);

        $journal = new ApplyJournal($this->journalPath);
        $entry = $journal->lastActive();
        $this->assertSame($applied['journal_id'], $entry['id']);
        $this->assertSame($plan['plan_hash'], $entry['plan_hash']);

        if (Schema::hasTable('laraslice_audit_logs')) {
            $this->assertTrue(DB::table('laraslice_audit_logs')
                ->where('action', 'declaration.apply')->where('slice', 'reading_log')->exists());
        }

        // Undo is also two-phase.
        $undoProposal = $this->tool('declaration_undo', ['journal_id' => $entry['id']]);
        $this->assertSame('requires_confirmation', $undoProposal['status']);
        $this->assertDirectoryExists($applied['target']);
        $this->approve($undoProposal['proposal']['id']);
        $undone = $this->tool('declaration_undo', [
            'journal_id' => $entry['id'], 'proposal_id' => $undoProposal['proposal']['id'],
        ]);
        $this->assertTrue($undone['success'], json_encode($undone));
        $this->assertDirectoryDoesNotExist($applied['target']);
        $this->assertNull($journal->lastActive());
    }

    public function test_apply_refuses_stale_plan_hash(): void
    {
        $blueprint = $this->draftBlueprint();
        $result = app(DeclarationTools::class)->apply(
            ['blueprint' => $blueprint, 'plan_hash' => str_repeat('a', 64)], 'agent:test', null);
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('stale', $result['error']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $result['current_plan_hash']);
    }

    public function test_cli_rollback_undoes_last_apply_with_json(): void
    {
        $blueprint = $this->draftBlueprint();
        $plan = $this->tool('declaration_plan', ['blueprint' => $blueprint]);
        $applied = app(DeclarationTools::class)->apply(
            ['blueprint' => $blueprint, 'plan_hash' => $plan['plan_hash']], 'agent:test', null);
        $this->assertTrue($applied['success'], json_encode($applied));

        // Dry run first: reports, removes nothing.
        $exit = Artisan::call('slice:rollback', ['--json' => true]);
        $payload = json_decode(Artisan::output(), true);
        $this->assertSame(0, $exit);
        $this->assertTrue($payload['dry_run']);
        $this->assertDirectoryExists($applied['target']);

        $exit = Artisan::call('slice:rollback', ['--last-apply' => true, '--yes' => true, '--json' => true]);
        $payload = json_decode(Artisan::output(), true);
        $this->assertSame(0, $exit);
        $this->assertTrue($payload['undone']);
        $this->assertDirectoryDoesNotExist($applied['target']);
    }
}
