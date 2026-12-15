<?php

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\Slices\Audit\Exceptions\AuditException;
use LaraSlice\Slices\Audit\Services\AuditPruneService;

/**
 * slice:audit-prune (B7, spec R5): the declared-retention prune.
 *
 * Retention comes from config `laraslice.audit.retention_days`
 * (code default null — undeclared rejects, nothing is removed).
 * The actor must be named: --actor, or the authenticated user.
 */
class SliceAuditPruneCommand extends Command
{
    use JsonOutput;

    /** Round 2 WS4: --json emits the generic envelope (see JsonOutput). */
    protected bool $jsonEnvelope = true;

    protected $signature = 'slice:audit-prune
                            {--actor= : Named actor performing the prune (C1 canonical form)}
                            {--force : Accepted for scheduler compatibility; pruning is not interactive} {--json : Emit one JSON object instead of text}';

    protected $description = 'Prune audit entries older than the declared retention period and record the prune itself';

    public function handle(AuditPruneService $service): int
    {
        $actor = $this->option('actor');
        if (($actor === null || trim((string) $actor) === '') && auth()->check()) {
            $actor = 'principal:'.auth()->id();
        }

        try {
            $result = $service->prune($actor !== null ? (string) $actor : null);
        } catch (AuditException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Pruned {$result['removed']} audit entries older than {$result['boundary_at']} (imported: {$result['removed_imported']}).");

        return self::SUCCESS;
    }
}
