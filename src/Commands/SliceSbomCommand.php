<?php

declare(strict_types=1);

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\LaraSliceServiceProvider;

/**
 * Phase 1 item 9: SBOM generation. Emits a CycloneDX 1.5
 * JSON software bill of materials from a composer.lock —
 * every locked package with its version, license(s),
 * package URL (purl) and dist hash — for the framework
 * package itself or any host app (--path to its lock file).
 */
final class SliceSbomCommand extends Command
{
    use JsonOutput;

    // --json: stdout already IS one CycloneDX JSON object; the
    // flag makes errors coded JSON and --out report a summary
    // object instead of a prose line.
    protected $signature = 'slice:sbom {--path= : Path to a composer.lock (default: the host app\'s)} {--out= : Write the SBOM to this file instead of stdout} {--dev : Include dev packages} {--json : Emit one JSON object instead of text}';

    protected $description = 'Generate a CycloneDX SBOM from composer.lock';

    public function handle(): int
    {
        $path = (string) ($this->option('path') ?: base_path('composer.lock'));
        if (! is_file($path)) {
            return $this->codedError('E_LOCK_NOT_FOUND', "composer.lock not found at {$path}", self::FAILURE);
        }
        $lock = json_decode((string) file_get_contents($path), true);
        if (! is_array($lock)) {
            return $this->codedError('E_LOCK_INVALID', "composer.lock at {$path} is not valid JSON", self::FAILURE);
        }
        $components = [];
        $sections = ['packages'];
        if ($this->option('dev')) {
            $sections[] = 'packages-dev';
        }
        foreach ($sections as $section) {
            foreach ($lock[$section] ?? [] as $package) {
                if (! is_array($package) || ! isset($package['name'])) {
                    continue;
                }
                $component = [
                    'type' => 'library',
                    'bom-ref' => 'pkg:composer/'.$package['name'].'@'.($package['version'] ?? ''),
                    'name' => (string) $package['name'],
                    'version' => (string) ($package['version'] ?? ''),
                    'purl' => 'pkg:composer/'.$package['name'].'@'.($package['version'] ?? ''),
                    'scope' => $section === 'packages-dev' ? 'optional' : 'required',
                ];
                $licenses = [];
                foreach ($package['license'] ?? [] as $license) {
                    $licenses[] = ['license' => ['id' => (string) $license]];
                }
                if ($licenses !== []) {
                    $component['licenses'] = $licenses;
                }
                $distSha = $package['dist']['shasum'] ?? ($package['source']['reference'] ?? null);
                if (is_string($distSha) && $distSha !== '') {
                    $component['hashes'] = [['alg' => strlen($distSha) === 40 ? 'SHA-1' : 'SHA-256', 'content' => $distSha]];
                }
                if (! empty($package['description'])) {
                    $component['description'] = (string) $package['description'];
                }
                $components[] = $component;
            }
        }
        usort($components, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));
        $sbom = [
            'bomFormat' => 'CycloneDX',
            'specVersion' => '1.5',
            'serialNumber' => 'urn:uuid:'.self::uuidFromHash(hash('sha256', (string) file_get_contents($path))),
            'version' => 1,
            'metadata' => [
                'timestamp' => date('c'),
                'tools' => [['vendor' => 'LaraSlice', 'name' => 'slice:sbom', 'version' => LaraSliceServiceProvider::VERSION]],
                'component' => ['type' => 'application', 'name' => basename(dirname($path)) ?: 'app'],
            ],
            'components' => $components,
        ];
        $json = json_encode($sbom, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
        $out = $this->option('out');
        if (is_string($out) && $out !== '') {
            file_put_contents($out, $json);
            if ($this->wantsJson()) {
                return $this->emitJson(['success' => true, 'command' => 'slice:sbom', 'out' => $out, 'components' => count($components)]);
            }
            $this->info('SBOM written to '.$out.' ('.count($components).' components)');
        } else {
            $this->line($json);
        }

        return self::SUCCESS;
    }

    /** Deterministic UUID from the lock hash (same lock → same serial). */
    private static function uuidFromHash(string $hex): string
    {
        return sprintf('%s-%s-%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), '5'.substr($hex, 13, 3), 'a'.substr($hex, 17, 3), substr($hex, 20, 12));
    }
}
