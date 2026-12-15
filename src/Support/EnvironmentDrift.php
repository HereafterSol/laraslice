<?php

declare(strict_types=1);

namespace LaraSlice\Support;

use LaraSlice\Core\Discovery\ManifestRepository;
use LaraSlice\Core\Discovery\SliceManager;

/**
 * Environment-to-Environment Declaration Drift Comparator (Phase 2 Item 4 — Read-Only).
 *
 * Compares slice declarations across two environments (e.g. current local declarations
 * vs an exported environment snapshot JSON/directory). Strictly read-only: produces
 * a structured diff report and never promotes or writes to any remote environment.
 */
final class EnvironmentDrift
{
    /**
     * Build a normalized snapshot of discovered app/package slices for export or comparison.
     *
     * @return array<string, array<string, mixed>> Keyed by normalized slice handle/name
     */
    public static function captureCurrent(?SliceManager $manager = null): array
    {
        $manager ??= app(SliceManager::class);
        $snapshot = [];

        foreach ($manager->discoveredSlices() as $slice) {
            $raw = is_file($slice->path.'/slice.yaml')
                ? ManifestRepository::read($slice->path.'/slice.yaml')
                : ManifestRepository::normalize($slice->toArray());

            $key = strtolower((string) ($raw['handle'] ?? $slice->name));
            $snapshot[$key] = self::normalizeEntry($raw, (string) $slice->name);
        }

        ksort($snapshot, SORT_STRING);

        return $snapshot;
    }

    /**
     * Load an environment snapshot from a directory of slices OR a JSON snapshot file.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function loadFromPath(string $path): array
    {
        if (is_file($path)) {
            $decoded = json_decode((string) file_get_contents($path), true);
            if (! is_array($decoded)) {
                return [];
            }
            $rows = isset($decoded['slices']) && is_array($decoded['slices']) ? $decoded['slices'] : $decoded;
            $out = [];
            foreach ($rows as $key => $entry) {
                if (is_array($entry)) {
                    $k = strtolower((string) ($entry['handle'] ?? $entry['name'] ?? $key));
                    $out[$k] = self::normalizeEntry($entry, (string) ($entry['name'] ?? $k));
                }
            }
            ksort($out, SORT_STRING);

            return $out;
        }

        if (! is_dir($path)) {
            return [];
        }

        $out = [];
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $file) {
            if ($file->isFile() && in_array($file->getFilename(), ['slice.yaml', 'slice.yml'], true)) {
                $raw = ManifestRepository::read($file->getPathname());
                $name = (string) ($raw['name'] ?? basename($file->getPath()));
                $key = strtolower((string) ($raw['handle'] ?? $name));
                $out[$key] = self::normalizeEntry($raw, $name);
            }
        }
        ksort($out, SORT_STRING);

        return $out;
    }

    /**
     * Compare two environment snapshots (read-only).
     *
     * @param  array<string, array<string, mixed>>  $source
     * @param  array<string, array<string, mixed>>  $target
     * @return array<string, mixed>
     */
    public static function compare(array $source, array $target, string $sourceLabel = 'staging', string $targetLabel = 'production'): array
    {
        $keys = array_values(array_unique(array_merge(array_keys($source), array_keys($target))));
        sort($keys, SORT_STRING);

        $diffs = [];
        $counts = [
            'matched' => 0,
            'modified' => 0,
            'added_in_source' => 0,
            'missing_in_source' => 0,
            'breaking' => 0,
        ];

        foreach ($keys as $key) {
            $a = $source[$key] ?? null;
            $b = $target[$key] ?? null;

            if ($a !== null && $b === null) {
                $counts['added_in_source']++;
                $diffs[] = [
                    'slice' => $a['name'] ?? $key,
                    'handle' => $key,
                    'status' => 'only_in_source',
                    'breaking' => false,
                    'changes' => ["Present in {$sourceLabel} ({$a['version']}), absent in {$targetLabel}."],
                ];

                continue;
            }

            if ($a === null && $b !== null) {
                $counts['missing_in_source']++;
                $counts['breaking']++;
                $diffs[] = [
                    'slice' => $b['name'] ?? $key,
                    'handle' => $key,
                    'status' => 'only_in_target',
                    'breaking' => true,
                    'changes' => ["Removed from {$sourceLabel}; still active in {$targetLabel}."],
                ];

                continue;
            }

            $changes = [];
            $breaking = false;

            if (($a['version'] ?? '') !== ($b['version'] ?? '')) {
                $changes[] = "Version changed: {$b['version']} -> {$a['version']}";
            }
            if (($a['multitenant'] ?? false) !== ($b['multitenant'] ?? false)) {
                $breaking = true;
                $changes[] = 'Multitenant flag changed.';
            }

            $aFields = $a['fields'] ?? [];
            $bFields = $b['fields'] ?? [];
            foreach (array_diff_key($bFields, $aFields) as $removed => $def) {
                $breaking = true;
                $changes[] = "Field removed: {$removed}";
            }
            foreach (array_diff_key($aFields, $bFields) as $added => $def) {
                $changes[] = "Field added: {$added} ({$def['type']})";
            }
            foreach (array_intersect_key($aFields, $bFields) as $shared => $aDef) {
                $bDef = $bFields[$shared];
                if (($aDef['type'] ?? '') !== ($bDef['type'] ?? '')) {
                    $breaking = true;
                    $changes[] = "Field '{$shared}' type changed: {$bDef['type']} -> {$aDef['type']}";
                }
            }

            $aPerms = $a['permissions'] ?? [];
            $bPerms = $b['permissions'] ?? [];
            if ($aPerms !== $bPerms) {
                $changes[] = 'Permissions changed ('.count($bPerms).' -> '.count($aPerms).')';
            }

            if ($changes === []) {
                $counts['matched']++;

                continue;
            }

            $counts['modified']++;
            if ($breaking) {
                $counts['breaking']++;
            }

            $diffs[] = [
                'slice' => $a['name'] ?? $key,
                'handle' => $key,
                'status' => 'drifted',
                'breaking' => $breaking,
                'changes' => $changes,
            ];
        }

        return [
            'read_only' => true,
            'source' => $sourceLabel,
            'target' => $targetLabel,
            'has_drift' => $diffs !== [],
            'summary' => $counts,
            'slices' => $diffs,
        ];
    }

    /** @return array<string, mixed> */
    private static function normalizeEntry(array $raw, string $name): array
    {
        $fields = [];
        foreach ((array) ($raw['fields'] ?? []) as $k => $def) {
            if (is_array($def)) {
                $handle = (string) ($def['handle'] ?? $def['name'] ?? $k);
                $fields[$handle] = [
                    'type' => (string) ($def['type'] ?? 'string'),
                    'required' => (bool) ($def['required'] ?? false),
                ];
            }
        }
        foreach ((array) ($raw['models'] ?? []) as $model) {
            if (! is_array($model)) {
                continue;
            }
            foreach ((array) ($model['fields'] ?? []) as $k => $def) {
                if (is_array($def)) {
                    $handle = (string) ($def['handle'] ?? $def['name'] ?? $k);
                    $fields[$handle] = [
                        'type' => (string) ($def['type'] ?? 'string'),
                        'required' => (bool) ($def['required'] ?? false),
                    ];
                }
            }
        }
        ksort($fields, SORT_STRING);

        $perms = [];
        foreach ((array) ($raw['permissions'] ?? []) as $p) {
            $perms[] = is_array($p) ? (string) ($p['slug'] ?? $p['name'] ?? '') : (string) $p;
        }
        $perms = array_values(array_filter(array_unique($perms)));
        sort($perms, SORT_STRING);

        return [
            'name' => $name,
            'handle' => strtolower((string) ($raw['handle'] ?? $name)),
            'version' => (string) ($raw['version'] ?? '1.0.0'),
            'multitenant' => (bool) ($raw['multitenant'] ?? false),
            'fields' => $fields,
            'permissions' => $perms,
        ];
    }
}
