<?php

/**
 * BlatUI vendored-snapshot manifest generator (Step 4).
 *
 *   php tools/generate-blatui-manifest.php [--check]
 *
 * Recomputes the file inventory + SHA-256 hashes in
 * conformance/ui/blatui-vendored-manifest.json from the shipped
 * starter tree, preserving the hand-maintained provenance
 * fields (upstream, license, patches). --check exits 1 on any
 * drift without writing (CI / conformance test mirror).
 *
 * The snapshot is the published starter set only; quarantined
 * components are counted separately and are NOT part of the
 * vendored surface an install receives.
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$manifestPath = $root.'/conformance/ui/blatui-vendored-manifest.json';
$check = in_array('--check', $argv, true);

$existing = json_decode((string) @file_get_contents($manifestPath), true);
if (! is_array($existing)) {
    fwrite(STDERR, "manifest missing/unreadable: {$manifestPath}\n");
    exit(1);
}

$inventory = function (string $relative) use ($root): array {
    $base = $root.'/'.$relative;
    $files = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base));
    foreach ($it as $file) {
        if ($file->isFile()) {
            $path = $relative.'/'.str_replace($base.'/', '', $file->getPathname());
            // Origin is honestly 'unrecorded' until upstream
            // provenance is captured; patch IDs map by area.
            $patches = match (true) {
                str_contains($path, '/css/blatui.css') => ['P1', 'P2', 'P3'],
                str_contains($path, '/js/') => ['P4', 'P5'],
                str_contains($path, '/views/components/') => ['P6'],
                default => [],
            };
            $files[$path] = [
                'sha256' => hash_file('sha256', $file->getPathname()),
                'bytes' => $file->getSize(),
                'origin' => 'unrecorded',
                'patches' => $patches,
            ];
        }
    }
    ksort($files);

    return $files;
};

$shipped = $inventory('resources/stubs/starter');
$quarantine = glob($root.'/resources/quarantine/blatui-ui/*.blade.php') ?: [];

$next = $existing;
$next['snapshot'] = [
    'pinned_at' => $existing['snapshot']['pinned_at'] ?? date('Y-m-d'),
    'file_count' => count($shipped),
    'total_bytes' => array_sum(array_column($shipped, 'bytes')),
    'tree_sha256' => hash('sha256', json_encode($shipped)),
    'quarantined_component_count' => count($quarantine),
];
$next['files'] = $shipped;
// Design assets outside the starter tree, pinned the same way.
$next['design_assets'] = [];
foreach (['resources/assets/sc-design-system.css', 'resources/kits/replica.css'] as $asset) {
    $next['design_assets'][$asset] = [
        'sha256' => hash_file('sha256', $root.'/'.$asset),
        'bytes' => filesize($root.'/'.$asset),
        'origin' => 'house',
    ];
}

if ($check) {
    $drift = ($existing['files'] ?? null) !== $shipped
        || ($existing['design_assets'] ?? null) !== $next['design_assets']
        || ($existing['snapshot']['tree_sha256'] ?? null) !== $next['snapshot']['tree_sha256'];
    echo $drift ? "DRIFT: vendored snapshot differs from manifest — regenerate and review the diff.\n"
        : "OK: {$next['snapshot']['file_count']} files, tree {$next['snapshot']['tree_sha256']}\n";
    exit($drift ? 1 : 0);
}

file_put_contents($manifestPath, json_encode($next, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
echo "Wrote {$manifestPath}: {$next['snapshot']['file_count']} files, tree {$next['snapshot']['tree_sha256']}\n";
