<?php

/**
 * THE single source for the File/Media slice manifests.
 * slice.yaml and slice.json are both generated from this array
 * by generate-manifests.php — never edit either manifest by hand.
 */
return [
    'name' => 'FileMedia',
    'title' => 'File/Media',
    'version' => '0.2.0',
    'description' => 'Media records for stored files: owner principal plus optional context reference, original filename as data, generated stored path on a non-public disk, MIME/extension allowlists, size cap and per-owner quotas at upload, authorised-only download (no public URLs), image variants as child records behind a generator adapter port, a virus-scan hook port that fails closed when a scan is required and no scanner is bound, and orphan detection/pruning. Ships inert behind the media gate.',
    'author' => 'LaraSlice Team',
    'icon' => 'image',
    'active' => true,
    'core' => false,
    'domain' => 'Platform',
    'declaration' => [
        'standard' => 'SliceContract',
        'slice' => 'filemedia',
        'declaration_version' => '0.2.0',
        'claim' => 'Experimental',
    ],
    'composition' => [
        'depends_on' => [
            ['slice' => 'users', 'required' => true, 'activation' => 'declared'],
        ],
    ],
    'models' => ['MediaRecord'],
    'permissions' => [
        ['slug' => 'media.view', 'name' => 'View Media', 'group' => 'Media'],
        ['slug' => 'media.edit', 'name' => 'Edit Media', 'group' => 'Media'],
    ],
    'navigation' => [
        'label' => 'Media',
        'route' => 'media.index',
        'icon' => 'image',
        'order' => 48,
        'group' => 'Platform',
        'permission' => 'media.view',
    ],
    'ui' => [
        'directory' => [
            'export' => false,
        ],
    ],
    'ui_benchmark' => [
        'references' => ['WordPress Media Library', 'Google Drive toolbar discipline'],
        'pattern_matrix' => [
            'layout' => 'Toolbar-first surface: search, type filter, sort, grid/list toggle above content',
            'search' => 'Text search on filename + filters: type, owner, date',
            'table_vs_grid' => 'Grid default for media (thumbnails); list for housekeeping (quotas, orphans)',
            'actions' => 'Primary: upload. Row: download, delete (confirmed). Bulk: delete selected',
            'detail' => 'Detail page/panel: large preview, variants, owner, context, checksum, storage facts',
            'create_edit' => 'Upload via dropzone with progress; no separate create form',
            'states' => 'Empty: dropzone-led empty state. Error: per-file upload errors listed',
            'settings' => 'Allowed types, size cap, quotas, variant sizes in Settings workspace (Media section)',
            'mobile' => 'Grid 2-up; toolbar collapses to search + filter sheet',
        ],
        'deviations' => 'Declared at programme start (2026-12-09); surfaces converge stage by stage per ui-benchmark programme S0-S6.',
    ],
    'settings' => [
        [
            'handle' => 'media',
            'title' => 'Media',
            'icon' => 'image',
            'description' => 'Operational media options. Changes apply immediately — no deploy or env edit needed. Allowed types can only be narrowed here, never widened past the declared list.',
            'fields' => [
                ['handle' => 'enabled', 'key' => 'media.enabled', 'label' => 'Enable Media surface', 'type' => 'toggle', 'default' => '0', 'help' => 'Ships inert while off. Enabling registers the admin surface on the next request.'],
                ['handle' => 'max_file_bytes', 'key' => 'media.max_file_bytes', 'label' => 'Max file size', 'type' => 'bytes_mb', 'default' => '10485760', 'help' => 'Applies to new uploads.'],
                ['handle' => 'quota_files', 'key' => 'media.quota_files', 'label' => 'Per-user file quota (0 = unlimited)', 'type' => 'number', 'default' => '0'],
                ['handle' => 'quota_bytes', 'key' => 'media.quota_bytes', 'label' => 'Per-user storage quota', 'type' => 'bytes_mb', 'default' => '0', 'help' => '0 = unlimited.'],
                ['handle' => 'allowed_extensions', 'key' => 'media.allowed_extensions', 'label' => 'Allowed types (narrows the declared list)', 'type' => 'chips', 'options' => ['pdf', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'txt', 'csv', 'zip'], 'default' => '', 'help' => 'The declared list is the ceiling — this can only narrow it. All selected = no narrowing.'],
                ['handle' => 'require_scan', 'key' => 'media.require_scan', 'label' => 'Require virus scan (uploads fail closed when no scanner is bound)', 'type' => 'toggle', 'default' => '0'],
                ['handle' => 'auto_variant', 'key' => 'media.auto_variant', 'label' => 'Generate image variants automatically', 'type' => 'toggle', 'default' => '1'],
                ['handle' => 'thumb_px', 'key' => 'media.thumb_px', 'label' => 'Thumbnail max edge (px)', 'type' => 'number', 'default' => '320'],
            ],
        ],
    ],
];
