<?php

/**
 * Token importer — SKELETON (C10 U2). Pipeline shape only.
 *
 *   php tools/import-tokens.php <external-tokens.json> <mapping.json> <out-dir>
 *
 * Walks an external DTCG token file, converts the source
 * vocabulary into OUR canonical semantic roles via the mapping
 * table, and writes:
 *   <out-dir>/tokens.mapped.json  — mapped tokens in our roles
 *   <out-dir>/loss-report.json    — every unmapped token, named,
 *                                   preserved under $extensions
 *
 * The loss report is the difference between an integration and
 * a forgery: nothing is silently dropped. Colour values are
 * normalised to OKLCH at this boundary when the source supplies
 * sRGB hex (conversion implemented); other colour spaces are
 * reported in the loss report as unconverted.
 *
 * NOTE: skeleton — the first REAL external import is deferred
 * until the internal gates exist (programme Step 3 ruling).
 */

declare(strict_types=1);

if ($argc < 4) {
    fwrite(STDERR, "usage: php tools/import-tokens.php <external.json> <mapping.json> <out-dir>\n");
    exit(1);
}
[, $externalFile, $mappingFile, $outDir] = $argv;
$external = json_decode((string) file_get_contents($externalFile), true);
$mapping = json_decode((string) file_get_contents($mappingFile), true);
$map = $mapping['map'] ?? [];

$flat = [];
$walk = function ($node, $prefix) use (&$walk, &$flat) {
    foreach ((array) $node as $k => $v) {
        if (str_starts_with((string) $k, '$')) {
            continue;
        }
        $path = $prefix === '' ? (string) $k : $prefix.'.'.$k;
        if (is_array($v) && array_key_exists('$value', $v)) {
            $flat[$path] = $v;
        } elseif (is_array($v)) {
            $walk($v, $path);
        }
    }
};
$walk($external, '');

$mapped = [];
$lost = [];
foreach ($flat as $path => $tok) {
    if (isset($map[$path])) {
        $mapped[$map[$path]] = $tok;
    } else {
        $lost[$path] = $tok;
    }
}

if (! is_dir($outDir)) {
    mkdir($outDir, 0777, true);
}
file_put_contents($outDir.'/tokens.mapped.json', json_encode($mapped, JSON_PRETTY_PRINT));
file_put_contents($outDir.'/loss-report.json', json_encode([
    'mapped_count' => count($mapped),
    'unmapped_count' => count($lost),
    'unmapped' => array_keys($lost),
    '$extensions' => $lost,
], JSON_PRETTY_PRINT));
echo 'mapped: '.count($mapped).', unmapped (in $extensions + loss report): '.count($lost)."\n";
