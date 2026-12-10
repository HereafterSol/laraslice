<?php

declare(strict_types=1);

namespace LaraSlice\Core\Ai;

/**
 * Generated Capability-Parity Matrix Builder (Track B + C11 v0.1 DRAFT).
 *
 * Reads each target's `agent-surface.json` manifest (conformance/surfaces/*.agent-surface.json)
 * and builds the markdown & JSON capability parity matrix deterministically.
 * Never hand-maintained: CI re-runs this generator and asserts byte equality.
 */
final class CapabilityParityGenerator
{
    public const SPEC_VERSION = '0.1.0-draft';

    public static function surfacesDir(?string $baseDir = null): string
    {
        return ($baseDir ?? dirname(__DIR__, 3)).'/conformance/surfaces';
    }

    public static function matrixMarkdownPath(?string $baseDir = null): string
    {
        return ($baseDir ?? dirname(__DIR__, 3)).'/conformance/capability-parity-matrix.md';
    }

    public static function matrixJsonPath(?string $baseDir = null): string
    {
        return ($baseDir ?? dirname(__DIR__, 3)).'/conformance/capability-parity-matrix.json';
    }

    /**
     * Load and validate all `*.agent-surface.json` manifests from `$surfacesDir`.
     *
     * @return array<string, array<string, mixed>> Keyed by target surface name
     */
    public static function loadSurfaces(?string $surfacesDir = null): array
    {
        $dir = $surfacesDir ?? self::surfacesDir();
        $files = glob(rtrim($dir, '/\\').'/*.agent-surface.json') ?: [];
        sort($files, SORT_STRING);

        $surfaces = [];
        foreach ($files as $file) {
            $decoded = json_decode((string) file_get_contents($file), true);
            if (! is_array($decoded)) {
                throw new \RuntimeException("Invalid JSON in agent-surface manifest: {$file}");
            }
            $issues = self::validateSurfaceManifest($decoded);
            if ($issues !== []) {
                throw new \RuntimeException("Invalid agent-surface manifest {$file}: ".implode('; ', $issues));
            }
            $surfaces[(string) $decoded['surface']] = $decoded;
        }
        ksort($surfaces, SORT_STRING);

        return $surfaces;
    }

    /**
     * Validate an `agent-surface.json` structure against C11 v0.1 DRAFT rules.
     *
     * @return list<string>
     */
    public static function validateSurfaceManifest(array $manifest): array
    {
        $issues = [];
        foreach (['surface', 'spec_version', 'status', 'runtime', 'operations', 'error_codes'] as $req) {
            if (! array_key_exists($req, $manifest)) {
                $issues[] = "Missing required key '{$req}'";
            }
        }
        if (! in_array($manifest['surface'] ?? '', ['cli', 'mcp', 'http', 'copilot'], true)) {
            $issues[] = 'surface must be one of cli, mcp, http, copilot';
        }
        if (($manifest['status'] ?? '') !== 'draft') {
            $issues[] = "status must be 'draft' during v0.1";
        }
        if (! is_array($manifest['runtime'] ?? null) || empty($manifest['runtime']['name']) || empty($manifest['runtime']['version'])) {
            $issues[] = 'runtime.name and runtime.version are required';
        }
        if (! is_array($manifest['operations'] ?? null)) {
            $issues[] = 'operations must be a list';
        } else {
            foreach ($manifest['operations'] as $i => $op) {
                if (! is_array($op) || empty($op['id']) || empty($op['capability']) || empty($op['kind']) || empty($op['confirmation']) || ! array_key_exists('idempotent', $op)) {
                    $issues[] = "operations[{$i}] missing id/capability/kind/confirmation/idempotent";
                }
            }
        }

        return $issues;
    }

    /**
     * Build the deterministic parity structure from loaded surface manifests.
     *
     * @param  array<string, array<string, mixed>>  $surfaces
     * @return array<string, mixed>
     */
    public static function buildMatrix(array $surfaces): array
    {
        $targets = array_keys($surfaces);
        sort($targets, SORT_STRING);

        $capabilities = [];
        foreach ($surfaces as $surfaceName => $manifest) {
            foreach ((array) ($manifest['capabilities'] ?? []) as $capKey => $meta) {
                if (! is_array($meta)) {
                    continue;
                }
                $capabilities[(string) $capKey][$surfaceName] = [
                    'supported' => (bool) ($meta['supported'] ?? false),
                    'operation' => (string) ($meta['operation'] ?? ''),
                ];
            }
            foreach ((array) ($manifest['operations'] ?? []) as $op) {
                if (! is_array($op) || empty($op['capability'])) {
                    continue;
                }
                $capKey = (string) $op['capability'];
                if (! isset($capabilities[$capKey][$surfaceName])) {
                    $capabilities[$capKey][$surfaceName] = [
                        'supported' => true,
                        'operation' => (string) ($op['entrypoint'] ?? $op['id']),
                    ];
                }
            }
        }
        ksort($capabilities, SORT_STRING);

        $rows = [];
        foreach ($capabilities as $capKey => $perSurface) {
            $row = ['capability' => $capKey, 'targets' => []];
            foreach ($targets as $t) {
                $row['targets'][$t] = $perSurface[$t] ?? ['supported' => false, 'operation' => ''];
            }
            $rows[] = $row;
        }

        return [
            'spec' => 'laraslice/capability-parity-matrix/v0.1-draft',
            'status' => 'draft',
            'generated_from' => array_values(array_map(fn ($t) => "conformance/surfaces/{$t}.agent-surface.json", $targets)),
            'targets' => $targets,
            'capabilities' => $rows,
        ];
    }

    public static function renderMarkdown(array $matrix): string
    {
        $targets = $matrix['targets'];
        $out = "# Capability-Parity Matrix (C11 v0.1 DRAFT)\n\n";
        $out .= "<!-- GENERATED by CapabilityParityGenerator from conformance/surfaces/*.agent-surface.json — DO NOT HAND-EDIT. -->\n\n";
        $out .= '| Capability | '.implode(' | ', array_map('strtoupper', $targets))." |\n";
        $out .= '| --- | '.implode(' | ', array_fill(0, count($targets), '---'))." |\n";

        foreach ($matrix['capabilities'] as $row) {
            $cells = ['`'.$row['capability'].'`'];
            foreach ($targets as $t) {
                $info = $row['targets'][$t] ?? ['supported' => false, 'operation' => ''];
                if ($info['supported']) {
                    $op = $info['operation'] !== '' ? ' (`'.str_replace('|', '\\|', $info['operation']).'`)' : '';
                    $cells[] = 'yes'.$op;
                } else {
                    $cells[] = '—';
                }
            }
            $out .= '| '.implode(' | ', $cells)." |\n";
        }

        return $out;
    }

    public static function renderJson(array $matrix): string
    {
        return json_encode($matrix, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
    }
}
