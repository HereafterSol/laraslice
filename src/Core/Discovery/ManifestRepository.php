<?php

namespace LaraSlice\Core\Discovery;

use Illuminate\Support\Facades\Log;
use LaraSlice\Generator\Provenance;
use Symfony\Component\Yaml\Yaml;

/**
 * Reads and writes slice manifests in one canonical shape.
 *
 * Phase 1 (YAML elimination): YAML is required; JSON-only slices must be migrated.
 * and auto-migrates JSON-only slices by writing YAML (JSON is kept).
 *
 * "fields" (and each "child_fields" table) is a map keyed by column name, e.g.
 * {"sku": {"name": "sku", "type": "string", ...}}. Manifests written as a list of
 * {name: ...} entries by earlier versions are converted when read.
 */
final class ManifestRepository
{
    public static function read(string $file): array
    {
        $contents = @file_get_contents($file);
        if ($contents === false) {
            throw new \RuntimeException("Slice manifest not found: {$file}");
        }

        if (self::isYamlPath($file)) {
            return self::parseYaml($contents, $file);
        }

        return self::normalize(json_decode($contents, true, flags: JSON_THROW_ON_ERROR));
    }

    /**
     * Phase 1 dual-read for a slice directory.
     *
     * Priority:
     *  1. Valid slice.yaml / slice.yml → use it (YAML wins)
     *  2. Malformed YAML → throw (Phase 4, no JSON fallback)
     *  3. JSON only → read JSON, write equivalent YAML (keep JSON), return JSON
     *  4. Neither → throw
     *
     * Does NOT delete JSON. Write-YAML-only is Phase 2.
     *
     * @return array<string, mixed>
     */
    public static function readFromSliceDir(string $dir): array
    {
        $dir = rtrim($dir, '/\\');
        $yaml = null;
        foreach (['slice.yaml', 'slice.yml'] as $name) {
            $candidate = $dir.DIRECTORY_SEPARATOR.$name;
            if (is_file($candidate)) {
                $yaml = $candidate;
                break;
            }
        }
        $json = $dir.DIRECTORY_SEPARATOR.'slice.json';
        $hasJson = is_file($json);

        if ($yaml !== null) {
            try {
                $manifest = self::read($yaml);
                // Round-trip check: re-dump and parse must match
                self::assertRoundTrip($manifest, $yaml);

                return $manifest;
            } catch (\Throwable $e) {
                throw new \RuntimeException(
                    "Malformed YAML at {$yaml}: ".$e->getMessage()
                    .' — fix the YAML or restore from git. JSON fallback was removed in Phase 4.'
                );
            }
        }

        if ($hasJson) {
            throw new \RuntimeException(
                "Slice at {$dir} is JSON-only. YAML is required. "
                .'Run: php artisan slice:migrate-json-to-yaml'
            );
        }

        throw new \RuntimeException("No slice.yaml in {$dir}. Run: php artisan slice:migrate-json-to-yaml");
    }

    private static function isYamlPath(string $file): bool
    {
        $lower = strtolower($file);

        return str_ends_with($lower, '.yaml') || str_ends_with($lower, '.yml');
    }

    /**
     * @return array<string, mixed>
     */
    private static function parseYaml(string $contents, string $file): array
    {
        if (! class_exists(Yaml::class)) {
            throw new \RuntimeException("symfony/yaml is required to read {$file}");
        }
        $data = Yaml::parse($contents);
        if (! is_array($data)) {
            throw new \RuntimeException("YAML manifest must be a map: {$file}");
        }

        return self::normalize($data);
    }

    /**
     * Migrated / existing YAML must parse back to the same normalized manifest.
     */
    private static function assertRoundTrip(array $manifest, string $yamlFile): void
    {
        if (! class_exists(Yaml::class)) {
            return;
        }
        $dumped = Yaml::dump(
            self::normalize($manifest),
            8,
            2,
            Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK
        );
        $reparsed = Yaml::parse($dumped);
        if (! is_array($reparsed)) {
            throw new \RuntimeException("YAML round-trip failed for {$yamlFile}");
        }
        $a = self::normalize($manifest);
        $b = self::normalize($reparsed);
        if ($a != $b) {
            throw new \RuntimeException("YAML round-trip mismatch for {$yamlFile}");
        }
    }

    /** @var array<string, true> */
    private static array $warned = [];

    private static function warnOnce(string $key, string $message): void
    {
        if (isset(self::$warned[$key])) {
            return;
        }
        self::$warned[$key] = true;
        self::warn($message);
    }

    private static function warn(string $message): void
    {
        if (class_exists(Log::class)) {
            try {
                Log::warning('[LaraSlice] '.$message);

                return;
            } catch (\Throwable $e) {
                // fall through
            }
        }
        error_log('[LaraSlice] '.$message);
    }

    public static function write(string $file, array $manifest): void
    {
        $json = json_encode(self::normalize($manifest), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        if (file_put_contents($file, $json, LOCK_EX) === false) {
            throw new \RuntimeException("Unable to write slice manifest: {$file}");
        }
    }

    public static function normalize(array $manifest): array
    {
        if (isset($manifest['fields']) && is_array($manifest['fields'])) {
            $manifest['fields'] = self::fieldMap($manifest['fields']);
        }
        foreach ($manifest['child_fields'] ?? [] as $table => $fields) {
            if (is_array($fields)) {
                $manifest['child_fields'][$table] = self::fieldMap($fields);
            }
        }

        return $manifest;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function fieldMap(array $fields): array
    {
        $map = [];
        foreach ($fields as $key => $field) {
            if (! is_array($field)) {
                continue;
            }
            $name = is_string($key) ? $key : ($field['name'] ?? $field['handle'] ?? null);
            if (! is_string($name) || $name === '') {
                continue;
            }
            $map[$name] = ['name' => $name] + $field;
        }

        return $map;
    }

    /**
     * Write the canonical slice.yaml (Phase 2: YAML is the only write target).
     *
     * @param  string  $pathOrDir  A slice directory, a slice.yaml path, or a path whose directory should receive slice.yaml.
     */
    public static function writeYaml(string $pathOrDir, array $manifest): void
    {
        if (is_dir($pathOrDir)) {
            $yamlPath = rtrim($pathOrDir, '/\\').DIRECTORY_SEPARATOR.'slice.yaml';
        } elseif (str_ends_with(strtolower($pathOrDir), '.json')) {
            $yamlPath = dirname($pathOrDir).DIRECTORY_SEPARATOR.'slice.yaml';
        } else {
            $yamlPath = $pathOrDir;
        }

        if (! class_exists(Yaml::class)) {
            throw new \RuntimeException('symfony/yaml is required to write slice.yaml');
        }

        $yaml = Yaml::dump(
            self::normalize($manifest),
            8,
            2,
            Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK
        );
        if (file_put_contents($yamlPath, $yaml, LOCK_EX) === false) {
            throw new \RuntimeException("Unable to write slice YAML: {$yamlPath}");
        }
    }

    /**
     * @deprecated Phase 2: writes YAML only. Kept so existing callers do not break.
     */
    public static function writeYamlTwin(string $jsonFile, array $manifest): void
    {
        self::writeYaml($jsonFile, $manifest);
    }

    /**
     * Phase 2: persist YAML only. Does not create or update JSON.
     *
     * @deprecated Name kept for callers. Use writeYaml().
     */
    public static function writeBoth(string $jsonFile, array $manifest): void
    {
        self::writeYaml($jsonFile, $manifest);

        // Phase 1 item 2: every sanctioned declaration write
        // (SliceModifier operations, toggles, sync) funnels
        // through here — refresh the provenance manifest so
        // tool-driven changes are not later misreported as
        // hand edits. No-op when the slice has no provenance
        // yet (e.g. mid-generation staging).
        try {
            Provenance::refresh(dirname($jsonFile));
        } catch (\Throwable) {
            // Provenance upkeep must never break a write.
        }
    }

    /**
     * Convert every JSON manifest under $root to slice.yaml.
     * JSON is deleted only when $deleteJson is true (explicit user choice).
     *
     * @return array{converted: int, skipped: int, deleted: int, paths: list<string>}
     */
    public static function migrateJsonToYaml(string $root, bool $dryRun = false, bool $deleteJson = false): array
    {
        $converted = 0;
        $skipped = 0;
        $deleted = 0;
        $paths = [];

        if (! is_dir($root)) {
            return compact('converted', 'skipped', 'deleted', 'paths');
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getFilename() !== 'slice.json') {
                continue;
            }
            $jsonPath = $file->getPathname();
            $dir = dirname($jsonPath);
            try {
                $manifest = self::read($jsonPath);
            } catch (\Throwable $e) {
                $skipped++;

                continue;
            }
            $paths[] = $dir;
            if (! $dryRun) {
                self::writeYaml($dir, $manifest);
                if ($deleteJson && is_file($jsonPath)) {
                    @unlink($jsonPath);
                    $deleted++;
                }
            }
            $converted++;
        }

        return compact('converted', 'skipped', 'deleted', 'paths');
    }

    /**
     * Line-oriented unified diff. Shared by Studio preview and CLI --diff.
     */
    public static function unifiedDiff(string $before, string $after, string $fromLabel = 'current', string $toLabel = 'proposed'): string
    {
        $a = explode("\n", $before);
        $b = explode("\n", $after);
        $out = ["--- {$fromLabel}", "+++ {$toLabel}"];
        $changes = 0;
        $max = max(count($a), count($b));
        for ($i = 0; $i < $max; $i++) {
            $left = $a[$i] ?? null;
            $right = $b[$i] ?? null;
            if ($left === $right) {
                continue;
            }
            $changes++;
            if ($changes > 200) {
                $out[] = '... truncated ...';
                break;
            }
            if ($left !== null) {
                $out[] = '-'.$left;
            }
            if ($right !== null) {
                $out[] = '+'.$right;
            }
        }

        return $changes === 0 ? '(no changes)' : implode("\n", $out);
    }
}
