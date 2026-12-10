<?php

namespace LaraSlice\Tests\Unit\Blueprint;

use LaraSlice\Blueprint\BlueprintValidationException;
use LaraSlice\Blueprint\BlueprintValidator;
use LaraSlice\Tests\TestCase;

/**
 * Fix pass (Workstream C): the Design editor loads a generated
 * slice's manifest as its source; plan() validates that source
 * against blueprint schema v1. The generator's dialect (ui_benchmark
 * from C10/U11, directory presentation, searchable columns, form
 * sections identified by name, field width/searchable) must be
 * accepted — before this fix, plan was impossible for every real
 * generated slice.
 */
class GeneratorDialectValidationTest extends TestCase
{
    public function test_validator_accepts_generator_ui_dialect(): void
    {
        $blueprint = [
            'name' => 'Flowpost',
            'models' => [[
                'handle' => 'flowpost',
                'table' => 'flowposts',
                'root' => true,
                'fields' => [
                    ['handle' => 'title', 'label' => 'Title', 'type' => 'string', 'required' => false],
                ],
            ]],
            'ui_benchmark' => [
                'references' => ['TODO: name the real-world product(s) this surface follows'],
                'pattern_matrix' => ['layout' => 'TODO'],
            ],
            'ui' => [
                'presentation' => ['create' => 'drawer', 'edit' => 'drawer'],
                'directory' => [
                    'presentation' => 'table',
                    'columns' => [
                        ['handle' => 'title', 'key' => 'title', 'label' => 'Title', 'formatter' => 'text', 'type' => 'text', 'sortable' => true, 'searchable' => true],
                    ],
                ],
                'forms' => [
                    'sections' => [[
                        'name' => 'General Information',
                        'title' => 'General Information',
                        'description' => null,
                        'grid' => 2,
                        'columns' => 2,
                        'fields' => [
                            ['handle' => 'title', 'label' => 'Title', 'span' => 1, 'width' => 50, 'searchable' => false, 'type' => 'string'],
                        ],
                    ]],
                ],
            ],
        ];

        $validator = new BlueprintValidator;
        $validated = $validator->validate($blueprint);

        $this->assertSame('Flowpost', $validated['name']);
        $this->assertSame('table', $validated['ui']['directory']['presentation']);
    }

    public function test_empty_string_domain_is_treated_as_absent(): void
    {
        // The Design factory serializes a domain-less slice with
        // `domain: ''`; that must not fail validation.
        $validated = (new BlueprintValidator)->validate([
            'name' => 'Flowpost',
            'domain' => '',
            'models' => [[
                'handle' => 'flowpost',
                'table' => 'flowposts',
                'root' => true,
                'fields' => [
                    ['handle' => 'title', 'label' => 'Title', 'type' => 'string', 'required' => false],
                ],
            ]],
        ]);

        $this->assertSame('Flowpost', $validated['name']);
        $this->assertArrayNotHasKey('domain', $validated);
    }

    /**
     * Demo Invoices finding: three of four persisted Invoices
     * declarations were rejected — generator-owned
     * active/namespace, runtime-read access.own_scope, empty
     * `options: {}` serialized onto every field, directory
     * report/create_label, and a form section identified by
     * handle. The bridge accepts/canonicalises the dialect
     * without dropping declaration content.
     */
    public function test_validator_bridges_persisted_manifest_dialect(): void
    {
        $validated = (new BlueprintValidator)->validate([
            'name' => 'Invoices',
            'active' => true,
            'namespace' => 'App\\Slices\\ERP\\Invoices',
            'access' => ['own_scope' => [['relation' => 'project', 'key' => 'client_id']]],
            'fields' => [
                'invoice_number' => ['name' => 'invoice_number', 'label' => 'Invoice Number', 'type' => 'string', 'nullable' => false, 'options' => []],
                'invoice_status_code' => ['name' => 'invoice_status_code', 'label' => 'Status', 'type' => 'select', 'nullable' => false, 'default' => 'draft', 'options' => []],
            ],
            'ui' => [
                'directory' => [
                    'create_label' => 'Create Invoice',
                    'report' => [
                        'title' => 'Sales Report',
                        'group_by' => 'customer_name',
                        'group_label' => 'Client',
                        'aggregates' => [
                            ['fn' => 'count', 'label' => 'Invoices'],
                            ['fn' => 'sum', 'column' => 'amount', 'label' => 'Total Sales'],
                        ],
                    ],
                    'columns' => [['handle' => 'invoice_number', 'label' => 'Invoice']],
                ],
                'forms' => ['sections' => [[
                    'handle' => 'items_section',
                    'title' => 'Items',
                    'grid' => 1,
                    'fields' => [['handle' => 'invoice_number']],
                ]]],
            ],
        ]);

        // Declaration content survives validation (an apply must
        // not silently drop own-scope narrowing or the report).
        $this->assertSame('project', $validated['access']['own_scope'][0]['relation']);
        $this->assertSame('Sales Report', $validated['ui']['directory']['report']['title']);
        $this->assertSame('Create Invoice', $validated['ui']['directory']['create_label']);
        $this->assertTrue($validated['active']);
        // Empty options artifact dropped; section handle
        // canonicalised to key.
        $this->assertArrayNotHasKey('options', $validated['models'][0]['fields'][0]);
        $this->assertSame('items_section', $validated['ui']['forms']['sections'][0]['key']);
        $this->assertArrayNotHasKey('handle', $validated['ui']['forms']['sections'][0]);
    }

    /** The bridge must not weaken genuinely-invalid rejection. */
    public function test_bridge_still_rejects_genuinely_invalid_blueprints(): void
    {
        $base = [
            'name' => 'Invoices',
            'models' => [[
                'handle' => 'invoice', 'table' => 'invoices', 'root' => true,
                'fields' => [['handle' => 'amount', 'label' => 'Total', 'type' => 'decimal']],
            ]],
        ];
        $cases = [
            'unknown top-level key' => [...$base, 'bogus_key' => 1],
            'non-bool active' => [...$base, 'active' => 'yes'],
            'malformed namespace' => [...$base, 'namespace' => 'not a namespace!'],
            'typo access key' => [...$base, 'access' => ['own_scopes' => [['field' => 'client_id']]]],
            'own_scope clause without field/relation' => [...$base, 'access' => ['own_scope' => [['key' => 'client_id']]]],
            'non-empty options on non-enum' => [...$base, 'models' => [[
                'handle' => 'invoice', 'table' => 'invoices', 'root' => true,
                'fields' => [['handle' => 'amount', 'label' => 'Total', 'type' => 'decimal', 'options' => ['a' => 'A']]],
            ]]],
            'enum with empty options' => [...$base, 'models' => [[
                'handle' => 'invoice', 'table' => 'invoices', 'root' => true,
                'fields' => [['handle' => 'state', 'label' => 'State', 'type' => 'enum', 'options' => []]],
            ]]],
            'report aggregate bad fn' => [...$base, 'ui' => ['directory' => ['report' => [
                'group_by' => 'customer_name',
                'aggregates' => [['fn' => 'median', 'label' => 'X']],
            ]]]],
            'report without group_by/compare' => [...$base, 'ui' => ['directory' => ['report' => ['title' => 'X']]]],
            'conflicting section key/handle' => [...$base, 'ui' => ['forms' => ['sections' => [[
                'key' => 'general', 'handle' => 'items_section', 'title' => 'Items', 'grid' => 1,
                'fields' => [['handle' => 'amount']],
            ]]]]],
        ];

        foreach ($cases as $label => $blueprint) {
            try {
                (new BlueprintValidator)->validate($blueprint);
                $this->fail("Case '{$label}' should have been rejected.");
            } catch (BlueprintValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
