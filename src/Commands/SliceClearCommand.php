<?php

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\Core\Discovery\SliceManager;

class SliceClearCommand extends Command
{
    use JsonOutput;

    /** Round 2 WS4: --json emits the generic envelope (see JsonOutput). */
    protected bool $jsonEnvelope = true;

    protected $signature = 'slice:clear {--json : Emit one JSON object instead of text}';

    protected $description = 'Remove the slice discovery cache file (run after copying a port tree, then slice:cache)';

    public function handle(SliceManager $manager): int
    {
        $manager->clearCache();
        $this->info('Slice discovery cache cleared successfully.');

        return self::SUCCESS;
    }
}
