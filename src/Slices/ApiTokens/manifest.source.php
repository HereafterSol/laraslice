<?php

/**
 * THE single source for the ApiTokens slice manifests. slice.yaml
 * and slice.json are both generated from this array by
 * generate-manifests.php — never edit either manifest by hand
 * (the Party/G1 lesson: hand-maintained twins drift).
 */
return [
    'name' => 'ApiTokens',
    'title' => 'API Tokens',
    'version' => '0.1.0',
    'description' => 'API tokens as capability objects over Sanctum personal access tokens: scoped, expiring, revocable (revocation is a state, never a delete; a revoked token never authenticates). The management surface ships inert behind the apitokens gate.',
    'author' => 'LaraSlice Team',
    'icon' => 'key-round',
    'active' => true,
    'core' => false,
    'domain' => 'Platform',
    'declaration' => [
        'standard' => 'SliceContract',
        'slice' => 'apitokens',
        'declaration_version' => '0.1.0',
        'claim' => 'Experimental',
    ],
    'composition' => [
        'depends_on' => [
            ['slice' => 'users', 'required' => true, 'activation' => 'declared'],
            ['slice' => 'auth', 'required' => false, 'activation' => 'declared'],
        ],
    ],
    'models' => ['ApiPersonalAccessToken'],
    'permissions' => [
        ['slug' => 'apitokens.view', 'name' => 'View API Tokens', 'group' => 'API Tokens'],
        ['slug' => 'apitokens.manage', 'name' => 'Manage API Tokens', 'group' => 'API Tokens'],
    ],
    'navigation' => [
        'label' => 'API Tokens',
        'route' => 'apitokens.index',
        'icon' => 'key-round',
        'order' => 45,
        'group' => 'Platform',
        'permission' => 'apitokens.view',
    ],
    // The token directory offers NO export: token metadata is a
    // management surface, not a report — and the declaration
    // defines no export for this slice. Without this opt-out,
    // SliceManager would auto-register the generic directory
    // export route, which 500s for this slice's custom listing.
    'ui' => [
        'directory' => [
            'export' => false,
        ],
    ],
    'ui_benchmark' => [
        'references' => ['GitHub personal access tokens (fine-grained)'],
        'pattern_matrix' => [
            'layout' => 'Single-purpose list page in shell; one primary action (New token) top-right',
            'search' => 'Filter by name/status; no global search (tokens are few, admin-scoped)',
            'table_vs_grid' => 'Table: name, scopes summary, last used, expiry, status',
            'actions' => 'Primary: create. Row: revoke. Bulk: none (deliberate — revocation is per-token)',
            'detail' => 'No detail page; shown-once secret at creation, metadata inline in row',
            'create_edit' => 'Create form: name, preset expiry choices, grouped scope checkboxes',
            'states' => 'Empty: explainer + create CTA. Error: inline field errors',
            'settings' => 'Token defaults (expiry, scope ceiling) in Settings workspace, not env',
            'mobile' => 'Table sheds to name + status + expiry; revoke in row menu',
        ],
        'deviations' => 'Declared at programme start (2026-12-09); surfaces converge stage by stage per ui-benchmark programme S0-S6.',
    ],
    'settings' => [
        [
            'handle' => 'apitokens',
            'title' => 'API Tokens',
            'icon' => 'key-round',
            'description' => 'Admin Mode gate. Changes apply immediately — no deploy or env edit needed.',
            'fields' => [
                ['handle' => 'enabled', 'key' => 'apitokens.enabled', 'label' => 'Enable API Tokens surface', 'type' => 'toggle', 'default' => '0', 'help' => 'Token management ships inert while off; issued tokens keep authenticating. Enabling registers the admin surface on the next request.'],
            ],
        ],
    ],
];
