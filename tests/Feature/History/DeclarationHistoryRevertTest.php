<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Feature\History;

use Illuminate\Filesystem\Filesystem;
use LaraSlice\Support\DeclarationHistory;
use LaraSlice\Tests\TestCase;

/**
 * Phase 1 item 3: history revert + down-migration plan over
 * the declaration ledger.
 */
final class DeclarationHistoryRevertTest extends TestCase
{
    private string $root;

    private string $sliceFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'laraslice-hist-'.bin2hex(random_bytes(6));
        mkdir($this->root.'/app/Slices/Notes', 0755, true);
        $this->sliceFile = $this->root.'/app/Slices/Notes/slice.yaml';
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->root);
        parent::tearDown();
    }

    private function manifest(array $tables): string
    {
        $models = '';
        foreach ($tables as $table) {
            $models .= "  -\n    handle: ".rtrim($table, 's')."\n    table: {$table}\n    fields: []\n";
        }

        return "name: Notes\nmodels:\n{$models}";
    }

    public function test_revert_restores_declaration_and_reports_down_migration_plan(): void
    {
        $history = new DeclarationHistory($this->root);
        file_put_contents($this->sliceFile, $this->manifest(['notes']));
        $first = $history->record('test');
        $this->assertNotNull($first);

        file_put_contents($this->sliceFile, $this->manifest(['notes', 'tags']));
        $second = $history->record('test');
        $this->assertNotNull($second);
        $this->assertCount(2, $history->entries());
        $this->assertNotSame([], $history->diff($second['id']));

        $plan = $history->revertPlan($first['id']);
        $this->assertNotNull($plan);
        $this->assertSame([['path' => 'app/Slices/Notes/slice.yaml', 'action' => 'restore']], $plan['actions']);
        $this->assertNotSame([], $plan['down_migration_plan']);
        $this->assertStringContainsString('tags', implode(' ', $plan['down_migration_plan']));

        $result = $history->revert($first['id'], 'test-revert');
        $this->assertNotNull($result);
        $this->assertStringContainsString('notes', (string) file_get_contents($this->sliceFile));
        $this->assertStringNotContainsString('tags', (string) file_get_contents($this->sliceFile));
        // The revert itself is a new ledger entry (append-only).
        $this->assertCount(3, $history->entries());
        $this->assertSame('test-revert', $history->entries()[0]['actor']);
    }

    public function test_state_at_and_unknown_entry(): void
    {
        $history = new DeclarationHistory($this->root);
        file_put_contents($this->sliceFile, $this->manifest(['notes']));
        $first = $history->record('test');
        $this->assertArrayHasKey('app/Slices/Notes/slice.yaml', $history->stateAt($first['id']) ?? []);
        $this->assertNull($history->stateAt('nope'));
        $this->assertNull($history->revertPlan('nope'));
        $this->assertNull($history->revert('nope', 'test'));
    }
}
