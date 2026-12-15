<?php

/**
 * THE single source for the Data Import slice manifests.
 * slice.yaml and slice.json are both generated from this array
 * by generate-manifests.php — never edit either manifest by hand.
 */
return [
    'name' => 'DataImport',
    'title' => 'Data Import',
    'version' => '0.1.0',
    'description' => 'Tabular file imports (CSV + XLSX, non-public storage, size cap) into a target slice under an import definition declared as data: field mapping with declared transforms (trim, lower, int, date, hash-verifier), natural key, and duplicate mode (skip or update). Definitions validated at definition time; every cell B9 formula-sanitised on the way in; dry-run writes nothing and returns a full report with per-row errors (line numbers + field names); commit writes valid rows, skips invalid rows and always reports written/skipped counts; re-import is idempotent under the natural key; verifier columns route through the B15 hash floor (below-floor quarantined, never imported as usable). Actor-stamped audit and import_runs history. Ships inert behind the dataimport gate.',
    'author' => 'LaraSlice Team',
    'icon' => 'upload',
    'active' => true,
    'core' => false,
    'domain' => 'Platform',
    'declaration' => [
        'standard' => 'SliceContract',
        'slice' => 'dataimport',
        'declaration_version' => '0.1.0',
        'claim' => 'Experimental',
    ],
    'composition' => [
        'depends_on' => [
            ['slice' => 'users', 'required' => true, 'activation' => 'declared'],
        ],
    ],
    'models' => ['ImportRun'],
    'permissions' => [
        ['slug' => 'dataimport.view', 'name' => 'View Data Import', 'group' => 'Data Import'],
        ['slug' => 'dataimport.edit', 'name' => 'Edit Data Import', 'group' => 'Data Import'],
    ],
    'navigation' => [
        'label' => 'Data Import',
        'route' => 'dataimport.index',
        'icon' => 'upload',
        'order' => 50,
        'group' => 'Platform',
        'permission' => 'dataimport.view',
    ],
    'ui' => [
        'directory' => [
            'export' => false,
        ],
    ],
    'ui_benchmark' => [
        'references' => ['HubSpot import'],
        'pattern_matrix' => [
            'layout' => 'Guided stepper in shell: upload, map, validate, commit, summary',
            'search' => 'Definition list filterable by name/target',
            'table_vs_grid' => 'Table for definitions and run history; grid never',
            'actions' => 'Primary: new import. Row: dry-run, commit, view report. Bulk: none',
            'detail' => 'Run detail: counts (total/written/skipped/updated) + per-row error report, downloadable',
            'create_edit' => 'Definitions are data: target, column mapping, transforms, natural key, duplicate mode',
            'states' => 'Empty: first-import explainer. Dry-run errors listed before any write',
            'settings' => 'Size limits and definition defaults in Settings workspace',
            'mobile' => 'Stepper stacks vertically; mapping table sheds to column pairs',
        ],
        'deviations' => 'Declared at programme start (2026-12-09); surfaces converge stage by stage per ui-benchmark programme S0-S6.',
    ],
    'settings' => [
        [
            'handle' => 'dataimport',
            'title' => 'Data Import',
            'icon' => 'upload',
            'description' => 'Admin Mode gate. Changes apply immediately — no deploy or env edit needed.',
            'fields' => [
                ['handle' => 'enabled', 'key' => 'dataimport.enabled', 'label' => 'Enable Data Import surface', 'type' => 'toggle', 'default' => '0', 'help' => 'Tabular imports ship inert while off. Enabling registers the import surface on the next request.'],
            ],
        ],
    ],
];
