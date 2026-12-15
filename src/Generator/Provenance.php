<?php

declare(strict_types=1);

namespace LaraSlice\Generator;

use LaraSlice\LaraSliceServiceProvider;

/**
 * Generation provenance + hand-edit boundary (Phase 1 items 2/8).
 *
 * Every generated slice carries a `provenance.json`: the
 * generator identity and version, the hash of the declaration
 * it was generated from, and a sha256 for every generated
 * file. That manifest is the boundary between generated code
 * and hand edits:
 *
 *   verify() compares the live tree against the manifest —
 *   a generated file whose bytes differ was hand-edited, a
 *   missing file was deleted by hand, an unlisted file was
 *   added by hand (additions are legitimate and never
 *   flagged as violations, only reported).
 *
 * Regeneration paths (blueprint apply) snapshot the old tree
 * before replacing it, so a hand edit is never destroyed
 * silently; verify() is also exposed as `slice:provenance`
 * for CI gates.
 */
final class Provenance
{
    public const FILE = 'provenance.json';

    /** @return array<string, string> relative path => sha256 (provenance.json itself excluded) */
    public static function hashTree(string $sliceDir): array
    {
        $hashes = [];
        if (! is_dir($sliceDir)) {
            return $hashes;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($sliceDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $rel = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($sliceDir) + 1));
            if ($rel === self::FILE) {
                continue;
            }
            $hashes[$rel] = (string) hash_file('sha256', $file->getPathname());
        }
        ksort($hashes);

        return $hashes;
    }

    /**
     * Build and write the provenance manifest for a slice tree.
     *
     * @return array<string, mixed> the manifest written
     */
    public static function write(string $sliceDir, ?string $declarationHash = null): array
    {
        if ($declarationHash === null) {
            $manifest = $sliceDir.'/slice.yaml';
            $declarationHash = is_file($manifest) ? (string) hash_file('sha256', $manifest) : '';
        }
        $data = [
            'generator' => 'laraslice/slice-generator',
            'generator_version' => LaraSliceServiceProvider::VERSION,
            'generated_at' => now()->format('c'),
            'declaration_hash' => $declarationHash,
            'files' => self::hashTree($sliceDir),
        ];
        file_put_contents(
            $sliceDir.'/'.self::FILE,
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n"
        );

        return $data;
    }

    /** @return array<string, mixed>|null */
    public static function read(string $sliceDir): ?array
    {
        $path = $sliceDir.'/'.self::FILE;
        if (! is_file($path)) {
            return null;
        }
        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @return array{status: string, modified: list<string>, missing: list<string>, added: list<string>}
     */
    public static function verify(string $sliceDir): array
    {
        $manifest = self::read($sliceDir);
        if ($manifest === null) {
            return ['status' => 'no-provenance', 'modified' => [], 'missing' => [], 'added' => []];
        }
        $recorded = is_array($manifest['files'] ?? null) ? $manifest['files'] : [];
        $current = self::hashTree($sliceDir);
        $modified = $missing = $added = [];
        foreach ($recorded as $rel => $hash) {
            if (! isset($current[$rel])) {
                $missing[] = $rel;
            } elseif ($current[$rel] !== $hash) {
                $modified[] = $rel;
            }
        }
        foreach (array_keys($current) as $rel) {
            if (! isset($recorded[$rel])) {
                $added[] = $rel;
            }
        }
        sort($modified);
        sort($missing);
        sort($added);

        return [
            'status' => ($modified === [] && $missing === []) ? 'ok' : 'hand-edited',
            'modified' => $modified,
            'missing' => $missing,
            'added' => $added,
        ];
    }

    /** Refresh the manifest after a sanctioned in-place update (e.g. SliceModifier). */
    public static function refresh(string $sliceDir): void
    {
        if (self::read($sliceDir) !== null) {
            self::write($sliceDir);
        }
    }
}
