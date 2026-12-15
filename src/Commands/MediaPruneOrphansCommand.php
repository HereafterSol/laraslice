<?php

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\Slices\FileMedia\Services\MediaService;

/**
 * Prune File/Media orphans (FM-R9): stored files with no media
 * record, and media records whose stored files vanished.
 * --dry-run reports only. Real runs are audited at the service
 * (media.orphans_pruned).
 */
class MediaPruneOrphansCommand extends Command
{
    use JsonOutput;

    /** Round 2 WS4: --json emits the generic envelope (see JsonOutput). */
    protected bool $jsonEnvelope = true;

    protected $signature = 'media:prune-orphans
        {--dry-run : Report orphans without removing anything} {--json : Emit one JSON object instead of text}';

    protected $description = 'Remove orphaned media files and media records whose files vanished (File/Media slice)';

    public function handle(MediaService $service): int
    {
        $result = $service->pruneOrphans((bool) $this->option('dry-run'));
        $this->info(sprintf(
            'Orphans: %d file(s), %d missing record(s); pruned %d file(s), %d record(s)%s.',
            count($result['orphan_files']),
            count($result['missing_media_ids']),
            $result['pruned_files'],
            $result['pruned_records'],
            $this->option('dry-run') ? ' (dry run)' : ''
        ));

        return self::SUCCESS;
    }
}
