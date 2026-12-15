<?php

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\Core\Discovery\SliceManager;
use LaraSlice\Support\DeclarationHistory;

class SliceCacheCommand extends Command
{
    use JsonOutput;

    /** Round 2 WS4: --json emits the generic envelope (see JsonOutput). */
    protected bool $jsonEnvelope = true;

    protected $signature = 'slice:cache {--json : Emit one JSON object instead of text}';

    protected $description = 'Create a slice discovery cache file for faster boot times in production (paths stored relative to base_path for portable clones)';

    public function handle(SliceManager $manager): int
    {
        $this->info('Discovering slices...');
        $manager->clearCache();
        $manager->discover(true); // entry point: operate on the slices as they are on disk now, not a boot-time registry

        $count = $manager->cacheSlices();
        $discovered = count($manager->discoveredSlices());

        $this->info("Successfully cached {$count} of {$discovered} discovered slice(s) to [{$manager->getCachedSlicesPath()}].");

        // Declaration history rides the cache pass: every
        // regen, port and Studio save flows through here, so
        // the ledger stays current without anyone remembering
        // to record. It is an audit convenience — it must
        // never fail the cache build.
        try {
            $entry = (new DeclarationHistory)->record('slice:cache', DeclarationHistory::currentPerson());
            if ($entry !== null) {
                $this->info("Declaration history: recorded {$entry['id']} — ".count($entry['changes']).' declaration change(s).');
            }
        } catch (\Throwable) {
        }

        return self::SUCCESS;
    }
}
