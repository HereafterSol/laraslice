<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Unit\Blueprint;

use LaraSlice\Blueprint\BlueprintApplier;
use LaraSlice\Blueprint\BlueprintLoader;
use LaraSlice\Blueprint\BlueprintPlanner;
use LaraSlice\Blueprint\BlueprintValidator;
use LaraSlice\Blueprint\ChangeClassifier;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Phase 1 item 1: plan classification (Decision 8) and the
 * destructive typed-confirmation gate in the applier.
 */
final class ChangeClassificationTest extends TestCase
{
    private string $temporaryDirectory;

    protected function setUp(): void
    {
        $this->temporaryDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'laraslice-classify-'.bin2hex(random_bytes(6));
        mkdir($this->temporaryDirectory, 0755, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->temporaryDirectory)) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->temporaryDirectory, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($iterator as $entry) {
                $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
            }
            rmdir($this->temporaryDirectory);
        }
    }

    public function test_new_slice_is_additive(): void
    {
        $blueprint = ['name' => 'Notes', 'models' => [['handle' => 'note', 'table' => 'notes', 'fields' => [['handle' => 'title', 'type' => 'string']]]]];
        $result = ChangeClassifier::classify($blueprint, null);
        $this->assertSame(ChangeClassifier::ADDITIVE, $result['class']);
    }

    public function test_added_field_is_altering_removed_field_is_destructive(): void
    {
        $existing = ['models' => [['handle' => 'note', 'table' => 'notes', 'fields' => [
            ['handle' => 'title', 'type' => 'string', 'required' => false],
            ['handle' => 'body', 'type' => 'text', 'required' => false],
        ]]]];
        $added = ['name' => 'Notes', 'models' => [['handle' => 'note', 'table' => 'notes', 'fields' => [
            ['handle' => 'title', 'type' => 'string'],
            ['handle' => 'body', 'type' => 'text'],
            ['handle' => 'pinned', 'type' => 'boolean'],
        ]]]];
        $this->assertSame(ChangeClassifier::ALTERING, ChangeClassifier::classify($added, $existing)['class']);

        $removed = ['name' => 'Notes', 'models' => [['handle' => 'note', 'table' => 'notes', 'fields' => [
            ['handle' => 'title', 'type' => 'string'],
        ]]]];
        $result = ChangeClassifier::classify($removed, $existing, static fn (string $t): ?int => $t === 'notes' ? 42 : null);
        $this->assertSame(ChangeClassifier::DESTRUCTIVE, $result['class']);
        $this->assertSame(['notes.body'], $result['removed_fields']);
        $this->assertSame(['notes' => 42], $result['row_counts']);
    }

    public function test_type_change_and_newly_required_are_destructive(): void
    {
        $existing = ['models' => [['handle' => 'note', 'table' => 'notes', 'fields' => [
            ['handle' => 'title', 'type' => 'string', 'required' => false],
        ]]]];
        $typed = ['name' => 'Notes', 'models' => [['handle' => 'note', 'table' => 'notes', 'fields' => [
            ['handle' => 'title', 'type' => 'text'],
        ]]]];
        $this->assertSame(ChangeClassifier::DESTRUCTIVE, ChangeClassifier::classify($typed, $existing)['class']);

        $required = ['name' => 'Notes', 'models' => [['handle' => 'note', 'table' => 'notes', 'fields' => [
            ['handle' => 'title', 'type' => 'string', 'required' => true],
        ]]]];
        $this->assertSame(ChangeClassifier::DESTRUCTIVE, ChangeClassifier::classify($required, $existing)['class']);
    }

    public function test_planner_embeds_classification_and_applier_gates_destructive(): void
    {
        $path = dirname(__DIR__, 3).'/blueprints/examples/service-desk.slice.yaml';
        $blueprint = (new BlueprintValidator)->validate((new BlueprintLoader)->load($path));
        $slices = $this->temporaryDirectory.'/Slices';
        $plan = (new BlueprintPlanner)->plan($blueprint, $slices);
        $this->assertSame(ChangeClassifier::ADDITIVE, $plan['classification']['class']);
        (new BlueprintApplier)->apply($blueprint, $plan, $slices, 'App\\Slices');

        // Remove one field from the first model → destructive.
        $mutated = $blueprint;
        array_pop($mutated['models'][0]['fields']);
        $plan2 = (new BlueprintPlanner)->plan($mutated, $slices);
        $this->assertSame(ChangeClassifier::DESTRUCTIVE, $plan2['classification']['class'], json_encode($plan2['classification']));

        try {
            (new BlueprintApplier)->apply($mutated, $plan2, $slices, 'App\\Slices', true);
            $this->fail('Destructive apply without typed confirmation must be refused.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('DESTRUCTIVE', $e->getMessage());
        }
        try {
            (new BlueprintApplier)->apply($mutated, $plan2, $slices, 'App\\Slices', true, 'WrongName');
            $this->fail('Destructive apply with a wrong typed name must be refused.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('DESTRUCTIVE', $e->getMessage());
        }
        $target = (new BlueprintApplier)->apply($mutated, $plan2, $slices, 'App\\Slices', true, (string) $mutated['name']);
        $this->assertDirectoryExists($target);
    }
}
