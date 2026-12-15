<?php

/**
 * THE single source for the Party slice manifests. slice.yaml and
 * slice.json are both generated from this array by
 * generate-manifests.php — never edit either manifest by hand
 * (the G1 lesson: hand-maintained twins drift).
 */
return [
    'name' => 'Party',
    'title' => 'Party',
    'version' => '0.1.0',
    'description' => 'Identity root: Person and Organization parties, the 1:1 principal link, and typed revocable memberships. Ships inert; behaviour attaches on declared activation.',
    'author' => 'LaraSlice Team',
    'icon' => 'users',
    'active' => true,
    'core' => false,
    'domain' => 'Platform',
    'declaration' => [
        'standard' => 'SliceContract',
        'slice' => 'party',
        'declaration_version' => '0.1.0',
        'claim' => 'Experimental',
    ],
    'composition' => [
        'depends_on' => [
            ['slice' => 'users', 'required' => false, 'activation' => 'declared'],
        ],
    ],
    'models' => ['Party', 'PartyPrincipal', 'PartyMembership'],
    'child_tables' => ['party_principals', 'party_memberships'],
    'permissions' => [
        ['slug' => 'party.view', 'name' => 'View Parties', 'group' => 'Party'],
        ['slug' => 'party.manage', 'name' => 'Manage Parties', 'group' => 'Party'],
        ['slug' => 'party.activate', 'name' => 'Activate Party Domain', 'group' => 'Party'],
    ],
    'ui_benchmark' => [
        'references' => ['Stripe customers record page', 'HubSpot companies relationship view'],
        'pattern_matrix' => [
            'layout' => 'Directory in shell; record page 2/3 + 1/3 (identity + relationships | facts/activity)',
            'search' => 'Search by name/handle; filter by kind (person/organization) and status',
            'table_vs_grid' => 'Table: name, kind, status, members count, created',
            'actions' => 'Primary: new party. Row: open record, deactivate. Bulk: none initially',
            'detail' => 'Record page: principals (linked logins), memberships (typed, revocable), audit trail',
            'create_edit' => 'Create form with kind choice (person/organization) first',
            'states' => 'Empty: explainer that Party is the identity root + create CTA',
            'settings' => 'Party lifecycle policy in Settings workspace',
            'mobile' => 'Record stacks: identity, then relationships, then activity',
        ],
        'deviations' => 'Declared at programme start (2026-12-09); surfaces converge stage by stage per ui-benchmark programme S0-S6.',
    ],
    'navigation' => [
        'label' => 'Parties',
        'route' => 'parties.index',
        'icon' => 'users',
        'order' => 47,
        'group' => 'Platform',
        'permission' => 'party.view',
    ],
    'settings' => [
        [
            'handle' => 'party',
            'title' => 'Party',
            'icon' => 'users',
            'description' => 'Admin Mode gate. Changes apply immediately — no deploy or env edit needed.',
            'fields' => [
                ['handle' => 'enabled', 'key' => 'party.enabled', 'label' => 'Activate Party domain', 'type' => 'toggle', 'default' => '0', 'help' => 'Party identity behaviour attaches to Users only while active. The Parties surface stays reachable either way.'],
            ],
        ],
    ],
];
