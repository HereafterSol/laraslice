<?php

/**
 * THE single source for the Notifications slice manifests.
 * slice.yaml and slice.json are both generated from this array
 * by generate-manifests.php — never edit either manifest by hand.
 */
return [
    'name' => 'Notifications',
    'title' => 'Notifications',
    'version' => '0.1.0',
    'description' => 'Typed notifications over in-app (database) and mail channels only: a declared type registry, templates as data with placeholder substitution, per-user per-channel preferences respected at dispatch, read/unread inbox state, and digest batching for mail. Asynchronous work flows through a job-dispatcher port a Queues/Jobs slice can later rebind. Ships inert behind the notifications gate.',
    'author' => 'LaraSlice Team',
    'icon' => 'bell',
    'active' => true,
    'core' => false,
    'domain' => 'Platform',
    'declaration' => [
        'standard' => 'SliceContract',
        'slice' => 'notifications',
        'declaration_version' => '0.1.0',
        'claim' => 'Experimental',
    ],
    'composition' => [
        'depends_on' => [
            ['slice' => 'users', 'required' => true, 'activation' => 'declared'],
        ],
    ],
    'models' => ['Notification', 'NotificationPreference', 'NotificationDigestBatch', 'NotificationTemplate'],
    'permissions' => [
        ['slug' => 'notifications.view', 'name' => 'View Notifications', 'group' => 'Notifications'],
        ['slug' => 'notifications.edit', 'name' => 'Edit Notifications', 'group' => 'Notifications'],
    ],
    'navigation' => [
        'label' => 'Notifications',
        'route' => 'notifications.index',
        'icon' => 'bell',
        'order' => 47,
        'group' => 'Platform',
        'permission' => 'notifications.view',
    ],
    'ui' => [
        'directory' => [
            'export' => false,
        ],
    ],
    'ui_benchmark' => [
        'references' => ['Linear inbox'],
        'pattern_matrix' => [
            'layout' => 'Inbox list in shell with unread badge; preferences as a type-by-channel grid',
            'search' => 'Filter by type and read state; tabs with counts',
            'table_vs_grid' => 'List (inbox rows), never a data table',
            'actions' => 'Row: mark read/unread, click-through to record. Bulk: mark all read',
            'detail' => 'Click-through to the originating record; no standalone detail page',
            'create_edit' => 'Templates are data (config + DB override); types declared in the registry',
            'states' => 'Empty: quiet "all caught up" state. Unread clearly badged',
            'settings' => 'Per-user channel preferences in-app; digest schedule in Settings workspace',
            'mobile' => 'Full-width rows; preferences grid stacks',
        ],
        'deviations' => 'Declared at programme start (2026-12-09); surfaces converge stage by stage per ui-benchmark programme S0-S6.',
    ],
    'settings' => [
        [
            'handle' => 'notifications',
            'title' => 'Notifications',
            'icon' => 'bell',
            'description' => 'Admin Mode gate. Changes apply immediately — no deploy or env edit needed.',
            'fields' => [
                ['handle' => 'enabled', 'key' => 'notifications.enabled', 'label' => 'Enable Notifications surface', 'type' => 'toggle', 'default' => '0', 'help' => 'Inbox and preferences ship inert while off; programmatic dispatch still works. Enabling registers the surface on the next request.'],
            ],
        ],
    ],
];
