<?php

/**
 * THE single source for the Webhooks slice manifests. slice.yaml
 * and slice.json are both generated from this array by
 * generate-manifests.php — never edit either manifest by hand.
 */
return [
    'name' => 'Webhooks',
    'title' => 'Webhooks',
    'version' => '0.1.0',
    'description' => 'Outbound webhooks: principal-owned https endpoints subscribed to a declared event catalogue; signed deliveries (HMAC-SHA256) with exponential-backoff retries, dead-lettering and manual redrive; SSRF-guarded at registration and delivery. Ships inert behind the webhooks gate.',
    'author' => 'LaraSlice Team',
    'icon' => 'webhook',
    'active' => true,
    'core' => false,
    'domain' => 'Platform',
    'declaration' => [
        'standard' => 'SliceContract',
        'slice' => 'webhooks',
        'declaration_version' => '0.1.0',
        'claim' => 'Experimental',
    ],
    'composition' => [
        'depends_on' => [
            ['slice' => 'users', 'required' => true, 'activation' => 'declared'],
        ],
    ],
    'models' => ['WebhookEndpoint', 'WebhookDelivery'],
    'permissions' => [
        ['slug' => 'webhooks.view', 'name' => 'View Webhooks', 'group' => 'Webhooks'],
        ['slug' => 'webhooks.edit', 'name' => 'Edit Webhooks', 'group' => 'Webhooks'],
    ],
    'navigation' => [
        'label' => 'Webhooks',
        'route' => 'webhooks.index',
        'icon' => 'webhook',
        'order' => 46,
        'group' => 'Platform',
        'permission' => 'webhooks.view',
    ],
    'ui' => [
        'directory' => [
            'export' => false,
        ],
    ],
    'ui_benchmark' => [
        'references' => ['Stripe webhooks'],
        'pattern_matrix' => [
            'layout' => 'Endpoint list in shell; endpoint detail page with deliveries tab',
            'search' => 'Filter endpoints by status/URL; deliveries by event/status',
            'table_vs_grid' => 'Tables: endpoints; deliveries (event, status, attempts, response)',
            'actions' => 'Primary: add endpoint. Row: open, disable, redrive dead letters. Bulk: none',
            'detail' => 'Endpoint detail: signing secret (rotatable), event subscriptions, delivery attempt inspector with request/response',
            'create_edit' => 'Create form: URL (SSRF-validated), event catalogue checkboxes, description',
            'states' => 'Empty: explainer + add CTA. Dead-letter state badged in human language (Delivery failed permanently)',
            'settings' => 'Retry/backoff policy as declared data with ceilings; local-dev HTTP flag env-only',
            'mobile' => 'Deliveries shed to event + status + time',
        ],
        'deviations' => 'Declared at programme start (2026-12-09); surfaces converge stage by stage per ui-benchmark programme S0-S6.',
    ],
    'settings' => [
        [
            'handle' => 'webhooks',
            'title' => 'Webhooks',
            'icon' => 'webhook',
            'description' => 'Operational webhook retry policy. Changes apply immediately — no deploy or env edit needed. Each step is kept within the declared ceilings (5 seconds to 24 hours) and the schedule always runs fastest-first.',
            'fields' => [
                ['handle' => 'enabled', 'key' => 'webhooks.enabled', 'label' => 'Enable Webhooks surface', 'type' => 'toggle', 'default' => '0', 'help' => 'Ships inert while off. Enabling registers the admin surface on the next request.'],
                ['handle' => 'backoff_first_seconds', 'key' => 'webhooks.backoff_first_seconds', 'label' => 'First retry delay (seconds)', 'type' => 'number', 'default' => '60'],
                ['handle' => 'backoff_second_seconds', 'key' => 'webhooks.backoff_second_seconds', 'label' => 'Second retry delay (seconds)', 'type' => 'number', 'default' => '300'],
                ['handle' => 'backoff_third_seconds', 'key' => 'webhooks.backoff_third_seconds', 'label' => 'Third retry delay (seconds)', 'type' => 'number', 'default' => '1500', 'help' => 'Later attempts reuse the third delay until the max-attempts limit marks the delivery dead.'],
            ],
        ],
    ],
];
