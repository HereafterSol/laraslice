<?php

declare(strict_types=1);

namespace LaraSlice\Core\Ai;

use LaraSlice\Core\Discovery\SliceManager;
use LaraSlice\Core\Discovery\SliceManifest;

/**
 * Slice Code Map Projector (Track B: `get_slice_code_map`).
 *
 * Returns the concrete generated and owned file paths on disk for a discovered
 * slice (manifest, models, controllers, services, contracts, migrations, routes,
 * views) cleanly within 8k context UTF-8 byte budgets.
 */
final class SliceCodeMap
{
    /**
     * Resolve a slice by handle/name or exact path and build its code map.
     *
     * @return array<string, mixed>
     */
    public static function forSlice(string $identifier, ?string $path = null, ?SliceManager $manager = null): array
    {
        $manager ??= app(SliceManager::class);
        $slice = self::resolveSlice($manager, $identifier, $path);
        if ($slice === null) {
            return CanonicalErrors::payload('E_SLICE_NOT_FOUND', "Slice '{$identifier}' was not found.");
        }

        return self::fromManifest($slice);
    }

    /** @return array<string, mixed> */
    public static function fromManifest(SliceManifest $slice): array
    {
        $dir = rtrim((string) $slice->path, '/\\');
        $raw = (array) ($slice->raw ?? []);

        $buckets = [
            'manifests' => [],
            'models' => self::scanRelative($dir, 'Models', '.php'),
            'contracts' => self::scanRelative($dir, 'Contracts', '.php'),
            'services' => self::scanRelative($dir, 'Services', '.php'),
            'controllers' => self::scanRelative($dir, 'Controllers', '.php'),
            'routes' => self::scanRelative($dir, 'Routes', '.php'),
            'migrations' => self::scanRelative($dir, 'Migrations', '.php'),
            'schemas' => self::scanRelative($dir, 'Schemas', '.php'),
            'views' => self::scanRelative($dir, 'Resources/views', '.blade.php'),
        ];

        foreach (['slice.yaml', 'slice.yml', 'slice.json'] as $file) {
            if (is_file($dir.'/'.$file)) {
                $buckets['manifests'][] = $file;
            }
        }

        $packageSlices = str_replace('\\', '/', (string) realpath(dirname(__DIR__, 2).'/Slices'));
        $normPath = str_replace('\\', '/', $dir);
        $isCore = $packageSlices !== '' && str_starts_with($normPath, $packageSlices);

        $map = [
            'success' => true,
            'slice' => (string) $slice->name,
            'handle' => strtolower((string) ($raw['handle'] ?? $slice->name)),
            'domain' => (string) ($raw['domain'] ?? $raw['module'] ?? 'General'),
            'namespace' => (string) ($raw['namespace'] ?? ''),
            'path' => $dir,
            'is_core' => $isCore,
            'files' => $buckets,
        ];
        $map['byte_length'] = ContextBudgets::measureUtf8Bytes($map);

        return $map;
    }

    private static function resolveSlice(SliceManager $manager, string $identifier, ?string $path): ?SliceManifest
    {
        $discovered = $manager->discoveredSlices();
        $needle = strtolower(trim($identifier));
        $normTargetPath = $path !== null && trim($path) !== ''
            ? rtrim(str_replace('\\', '/', trim($path)), '/')
            : null;

        foreach ($discovered as $slice) {
            $slicePath = rtrim(str_replace('\\', '/', (string) $slice->path), '/');
            if ($normTargetPath !== null && $slicePath !== $normTargetPath) {
                continue;
            }
            $handle = strtolower((string) ($slice->raw['handle'] ?? $slice->name));
            if (strtolower((string) $slice->name) === $needle || $handle === $needle || $slicePath === $needle) {
                return $slice;
            }
        }

        return null;
    }

    /** @return list<string> */
    private static function scanRelative(string $baseDir, string $subDir, string $suffix): array
    {
        $target = $baseDir.'/'.$subDir;
        if (! is_dir($target)) {
            return [];
        }

        $files = [];
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($target, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), $suffix)) {
                $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($baseDir) + 1));
                $files[] = $rel;
            }
        }
        sort($files, SORT_STRING);

        return $files;
    }
}
