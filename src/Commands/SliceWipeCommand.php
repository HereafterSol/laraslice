<?php

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\Commands\Concerns\PromptsSafely;
use LaraSlice\Core\Discovery\SliceManager;
use LaraSlice\Generator\SliceSeederService;

class SliceWipeCommand extends Command
{
    use JsonOutput;

    /** Round 2 WS4: --json emits the generic envelope (see JsonOutput). */
    protected bool $jsonEnvelope = true;

    use PromptsSafely;

    protected $signature = 'slice:wipe 
                            {slice? : The name of the slice to wipe} 
                            {--domain= : Wipe all slices within a domain} 
                            {--force : Skip confirmation prompt} {--json : Emit one JSON object instead of text}';

    protected $description = 'Wipe (truncate) all records from tables of a slice or domain';

    public function handle(SliceSeederService $seeder, SliceManager $manager): int
    {
        $sliceName = $this->argument('slice');
        $domainName = $this->option('domain');
        $force = $this->option('force');

        if (! $sliceName && ! $domainName) {
            $this->error('Please specify either a slice name or --domain= option.');
            $this->line('Example: <fg=yellow>php artisan slice:wipe Contacts --force</>');

            return Command::FAILURE;
        }

        $target = $domainName ? "all slices in domain [{$domainName}]" : "slice [{$sliceName}]";

        if (! $force && ! $this->safeConfirm("⚠️ Are you sure you want to WIPE all records from {$target}? This cannot be undone!", false)) {
            $this->info('Operation cancelled.');

            return Command::SUCCESS;
        }

        try {
            if ($domainName) {
                $this->info("🧹 Wiping table data for domain: [{$domainName}]...");
                $result = $seeder->wipeDomain($domainName);
            } else {
                $this->info("🧹 Wiping table data for slice: [{$sliceName}]...");
                $result = $seeder->wipeSlice($sliceName);
            }
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            $this->error('❌ '.$e->getMessage());

            return Command::FAILURE;
        }

        if (! $result['success']) {
            $this->error('❌ Wipe failed: '.($result['message'] ?? 'Unknown error'));

            return Command::FAILURE;
        }

        $this->info('✅ '.$result['message']);
        if (! empty($result['tables'])) {
            $this->line('Truncated tables: <fg=cyan>'.implode(', ', $result['tables']).'</>');
        }

        return Command::SUCCESS;
    }
}
