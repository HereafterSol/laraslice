<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Feature\Generator;

use LaraSlice\Blueprint\BlueprintApplier;
use LaraSlice\Blueprint\BlueprintLoader;
use LaraSlice\Blueprint\BlueprintPlanner;
use LaraSlice\Blueprint\BlueprintStudioController;
use LaraSlice\Blueprint\BlueprintValidator;
use LaraSlice\Core\Discovery\ManifestRepository;
use LaraSlice\Generator\SliceGenerator;
use LaraSlice\Tests\TestCase;

/**
 * SC-02 regression: select options must survive every path —
 * the generator's default status field, `in:`-rule-only select
 * declarations, the searchable-select form swap (both
 * `searchable` and blueprint-dialect `is_searchable`), the
 * Studio sanitize pass, the design-factory YAML sync, and the
 * billing blueprint's generated Invoice manifest/form.
 */
final class SelectOptionsRegressionTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/ls-selectopts-'.uniqid();
        mkdir($this->root, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->root);
        parent::tearDown();
    }

    private function removeTree(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir.'/'.$entry;
            is_dir($path) ? $this->removeTree($path) : unlink($path);
        }
        rmdir($dir);
    }

    public function test_default_status_select_carries_options_into_manifest_and_form(): void
    {
        $sliceDir = (new SliceGenerator($this->root, 'App\\Slices'))->generate('Widget');

        $manifest = ManifestRepository::read($sliceDir.'/slice.yaml');
        $this->assertSame(
            ['draft' => 'Draft', 'active' => 'Active', 'archived' => 'Archived'],
            $manifest['fields']['status']['options'] ?? null
        );

        $form = (string) file_get_contents($sliceDir.'/Resources/views/form.blade.php');
        $this->assertStringContainsString('<option value="draft"', $form);
        $this->assertStringContainsString('<option value="active"', $form);
        $this->assertStringContainsString('<option value="archived"', $form);
    }

    public function test_select_options_derive_from_in_rule_when_no_options_map_declared(): void
    {
        $sliceDir = (new SliceGenerator($this->root, 'App\\Slices'))->generate('Ticket', [
            ['name' => 'title', 'type' => 'string', 'nullable' => false],
            ['name' => 'priority', 'type' => 'select', 'nullable' => false, 'default' => 'low', 'rules' => ['required', 'string', 'in:low,high,urgent']],
        ]);

        $manifest = ManifestRepository::read($sliceDir.'/slice.yaml');
        $this->assertSame(
            ['low' => 'Low', 'high' => 'High', 'urgent' => 'Urgent'],
            $manifest['fields']['priority']['options'] ?? null
        );

        $form = (string) file_get_contents($sliceDir.'/Resources/views/form.blade.php');
        $this->assertStringContainsString('<option value="urgent"', $form);
    }

    public function test_searchable_section_select_keeps_options_in_both_dialects(): void
    {
        foreach (['searchable', 'is_searchable'] as $i => $dialectKey) {
            $sliceDir = (new SliceGenerator($this->root, 'App\\Slices'))->generate('SearchWidget'.$i, [
                ['name' => 'title', 'type' => 'string', 'nullable' => false],
                ['name' => 'status', 'type' => 'select', 'nullable' => false, 'default' => 'draft', 'options' => ['draft' => 'Draft', 'sent' => 'Sent', 'paid' => 'Paid']],
            ], false, [
                'ui' => [
                    'forms' => [
                        'sections' => [
                            [
                                'key' => 'general',
                                'title' => 'General Information',
                                'grid' => 2,
                                'fields' => [
                                    ['handle' => 'title', 'span' => 1],
                                    ['handle' => 'status', 'span' => 1, $dialectKey => true],
                                ],
                            ],
                        ],
                    ],
                ],
            ]);

            $form = (string) file_get_contents($sliceDir.'/Resources/views/form.blade.php');
            $this->assertStringContainsString('<x-ui.searchable-select name="status"', $form, $dialectKey);
            $this->assertStringContainsString(":options=\"['draft' => 'Draft', 'sent' => 'Sent', 'paid' => 'Paid']\"", $form, $dialectKey);
            $this->assertStringContainsString(":value=\"old('status', \$form->status ?? '')\"", $form, $dialectKey);
        }
    }

    public function test_sanitize_blueprint_preserves_select_type_and_options(): void
    {
        $controller = (new \ReflectionClass(BlueprintStudioController::class))->newInstanceWithoutConstructor();

        $sanitized = $controller->sanitizeBlueprint([
            'name' => 'Invoices',
            'models' => [[
                'handle' => 'invoice',
                'table' => 'invoices',
                'root' => true,
                'fields' => [
                    ['handle' => 'status', 'label' => 'Invoice Status', 'type' => 'select', 'required' => true, 'options' => ['draft' => 'Draft', 'paid' => 'Paid']],
                    ['handle' => 'stage', 'label' => 'Stage', 'type' => 'select', 'required' => false, 'options' => ['new', 'done']],
                ],
            ]],
        ]);

        $fields = array_column($sanitized['models'][0]['fields'], null, 'handle');
        $this->assertSame('select', $fields['status']['type']);
        $this->assertSame(['draft' => 'Draft', 'paid' => 'Paid'], $fields['status']['options']);
        $this->assertSame('select', $fields['stage']['type']);
        $this->assertSame(['new' => 'New', 'done' => 'Done'], $fields['stage']['options']);
    }

    public function test_design_factory_sync_emits_options_for_select_and_enum(): void
    {
        $factory = (string) file_get_contents(dirname(__DIR__, 3).'/resources/assets/design-factory.js');

        $this->assertStringContainsString(
            "(f.type === 'enum' || f.type === 'select' || f.input_type === 'select') && f.options",
            $factory
        );
    }

    public function test_generated_invoice_manifest_and_form_carry_status_values(): void
    {
        $blueprint = (new BlueprintLoader)->parse(
            (string) file_get_contents(dirname(__DIR__, 3).'/blueprints/templates/billing.slice.yaml'),
            'yaml'
        );
        $controller = (new \ReflectionClass(BlueprintStudioController::class))->newInstanceWithoutConstructor();
        $blueprint = (new BlueprintValidator)->validate($controller->sanitizeBlueprint($blueprint));
        $plan = (new BlueprintPlanner)->plan($blueprint, $this->root.'/Slices');
        $target = (new BlueprintApplier)->apply($blueprint, $plan, $this->root.'/Slices', 'App\\Slices');

        $manifest = ManifestRepository::read($target.'/slice.yaml');
        $this->assertSame(
            ['draft' => 'Draft', 'sent' => 'Sent', 'paid' => 'Paid', 'overdue' => 'Overdue', 'void' => 'Void'],
            $manifest['fields']['status']['options'] ?? null
        );

        $form = (string) file_get_contents($target.'/Resources/views/form.blade.php');
        foreach (['draft', 'sent', 'paid', 'overdue', 'void'] as $value) {
            $this->assertStringContainsString('<option value="'.$value.'"', $form);
        }
    }
}
