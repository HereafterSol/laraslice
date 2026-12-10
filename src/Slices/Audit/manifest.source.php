<?php

/**
 * THE single source for the Audit slice manifests. slice.yaml and
 * slice.json are both generated from this array by
 * generate-manifests.php — never edit either manifest by hand
 * (the G1 lesson: hand-maintained twins drift).
 */
return [
    'name' => 'Audit',
    'title' => 'Audit Log',
    'version' => '0.1.0',
    'description' => 'The append-only trail as a first-class slice: C1 canonical actor stamps, atomic writes (no action without its entry), a security-event vocabulary, scope-bound reads, declared-retention prune, and runtime-layer hash-chain tamper-evidence. Storage stays the existing laraslice_audit_logs table.',
    'author' => 'LaraSlice Team',
    'icon' => 'scroll-text',
    'active' => true,
    'core' => true,
    'domain' => 'Platform',
    'declaration' => [
        'standard' => 'SliceContract',
        'slice' => 'audit',
        'declaration_version' => '0.5.0',
        'claim' => 'Experimental',
    ],
    'composition' => [
        'depends_on' => [
            ['slice' => 'users', 'required' => false, 'activation' => 'declared'],
        ],
    ],
    'models' => [],
    'child_tables' => ['laraslice_audit_logs'],
    'permissions' => [
        ['slug' => 'audit.view', 'name' => 'View Audit Log', 'group' => 'Audit'],
        ['slug' => 'audit.prune', 'name' => 'Prune Audit Log', 'group' => 'Audit'],
    ],
    'navigation' => [
        'label' => 'Audit Log',
        'route' => 'audit.index',
        'icon' => 'scroll-text',
        'order' => 90,
        'group' => 'Platform',
        'permission' => 'audit.view',
    ],
    'ui_benchmark' => [
        'references' => ['GitHub audit log', 'AWS CloudTrail event detail'],
        'pattern_matrix' => [
            'layout' => 'Full-width log surface in admin shell; facet rail + table',
            'search' => 'Qualifier/facet search: actor, action, target, date range, outcome',
            'table_vs_grid' => 'Table: time, actor (resolved name), action, target, outcome',
            'actions' => 'Primary: export filtered view. Row: open detail. Bulk: none',
            'detail' => 'Detail drawer/page: payload diff (old to new) + hash-chain integrity status',
            'create_edit' => 'No create/edit — append-only by design',
            'states' => 'Empty: "no events match" with clear-filters action. Loading: skeleton rows',
            'settings' => 'Retention/prune policy in Settings workspace',
            'mobile' => 'Rows collapse to action + actor + time; detail becomes full-screen takeover',
        ],
        'deviations' => 'Declared at programme start (2026-12-09); surfaces converge stage by stage per ui-benchmark programme S0-S6.',
    ],
];
