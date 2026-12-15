<?php

declare(strict_types=1);

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\Core\Ai\SliceCodeMap;
use LaraSlice\Core\Discovery\SliceManager;

/**
 * Track B: CLI parity for `get_slice_code_map`.
 *
 * Prints the concrete generated and owned file paths for a slice within the 8k
 * UTF-8 byte budget without reading the entire tree manually.
 */
final class SliceCodeMapCommand extends Command
{
    use JsonOutput;

    protected $signature = 'slice:code-map
                            {slice : Slice name, handle, or path}
                            {--path= : Exact slice directory path when slice names collide}
                            {--format=text : Output format: text or json} {--json : Emit one JSON object instead of text}';

    protected $description = 'Inspect the concrete files owned by a slice (manifest, models, controllers, services, contracts, routes, views).';

    public function handle(SliceManager $manager): int
    {
        $this->beginJson();
        $manager->discover(true);

        $slice = (string) $this->argument('slice');
        $path = $this->option('path') ? (string) $this->option('path') : null;
        $map = SliceCodeMap::forSlice($slice, $path, $manager);

        if (! ($map['success'] ?? false)) {
            $err = $map['error'] ?? ['code' => 'E_SLICE_NOT_FOUND', 'message' => "Slice '{$slice}' not found."];

            return $this->codedError((string) $err['code'], (string) $err['message'], self::FAILURE);
        }

        if ($this->wantsJson()) {
            return $this->emitJson($map);
        }

        $this->info("Code map: {$map['slice']} ({$map['path']}) [{$map['byte_length']} bytes]");
        foreach ($map['files'] as $bucket => $entries) {
            if ($entries === []) {
                continue;
            }
            $this->line('  '.$bucket.':');
            foreach ($entries as $file) {
                $this->line('    - '.$file);
            }
        }

        return self::SUCCESS;
    }
}
