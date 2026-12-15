<?php

/**
 * THE single source for the Queues/Jobs slice manifests.
 * slice.yaml and slice.json are both generated from this array
 * by generate-manifests.php — never edit either manifest by hand.
 */
return [
    'name' => 'QueuesJobs',
    'title' => 'Queues/Jobs',
    'version' => '0.1.0',
    'description' => 'Queues/Jobs governance over the runtime\'s own database-queue store (jobs / failed_jobs tables — no parallel store, database driver as the documented default, no Redis): a job registry declaring policy as data (queue, max attempts, timeout, backoff), a queue-backed dispatcher that applies registry policy and is the real implementation of the Notifications NT-R7 dispatch port, a permission-gated failed-job admin surface (list with unregistered jobs flagged, retry, forget — audited), and a read-only queue health summary. Ships inert behind the queues gate.',
    'author' => 'LaraSlice Team',
    'icon' => 'list-checks',
    'active' => true,
    'core' => false,
    'domain' => 'Platform',
    'declaration' => [
        'standard' => 'SliceContract',
        'slice' => 'queuesjobs',
        'declaration_version' => '0.1.0',
        'claim' => 'Experimental',
    ],
    'composition' => [
        'depends_on' => [
            ['slice' => 'users', 'required' => true, 'activation' => 'declared'],
        ],
    ],
    'models' => [],
    'permissions' => [
        ['slug' => 'queues.view', 'name' => 'View Queues', 'group' => 'Queues'],
        ['slug' => 'queues.edit', 'name' => 'Edit Queues', 'group' => 'Queues'],
    ],
    'navigation' => [
        'label' => 'Queues',
        'route' => 'queues.index',
        'icon' => 'list-checks',
        'order' => 49,
        'group' => 'Platform',
        'permission' => 'queues.view',
    ],
    'ui' => [
        'directory' => [
            'export' => false,
        ],
    ],
    'ui_benchmark' => [
        'references' => ['Laravel Horizon'],
        'pattern_matrix' => [
            'layout' => 'Health first: status cards (pending/failed/throughput) above registry and failed jobs',
            'search' => 'Filter failed jobs by queue/job; registry filterable by name',
            'table_vs_grid' => 'Tables: registry (policy as data) and failed jobs',
            'actions' => 'Row: retry, forget (both audited). Bulk: retry all on a queue (planned)',
            'detail' => 'Failed-job inspector: exception, payload, attempts (drawer or detail section)',
            'create_edit' => 'No create — jobs are code; policy (retries/timeout) edited as declared data',
            'states' => 'Empty: "no failed jobs" positive state. Stale health clearly timestamped',
            'settings' => 'Queue defaults in Settings workspace; per-job policy in the registry',
            'mobile' => 'Health cards stack; failed rows shed payload column',
        ],
        'deviations' => 'Declared at programme start (2026-12-09); surfaces converge stage by stage per ui-benchmark programme S0-S6.',
    ],
    'settings' => [
        [
            'handle' => 'queues',
            'title' => 'Queues & Jobs',
            'icon' => 'list-checks',
            'description' => 'Admin Mode gate. Changes apply immediately — no deploy or env edit needed.',
            'fields' => [
                ['handle' => 'enabled', 'key' => 'queues.enabled', 'label' => 'Enable Queues & Jobs surface', 'type' => 'toggle', 'default' => '0', 'help' => 'Queue governance ships inert while off; Laravel queues keep running. Enabling registers the surface on the next request.'],
            ],
        ],
    ],
];
