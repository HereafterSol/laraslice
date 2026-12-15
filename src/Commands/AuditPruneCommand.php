<?php

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\Commands\Concerns\PromptsSafely;
use LaraSlice\Core\Audit\AuditLogger;
use LaraSlice\Support\SchemaCache;

class AuditPruneCommand extends Command
{
    use JsonOutput;

    /** Round 2 WS4: --json emits the generic envelope (see JsonOutput). */
    protected bool $jsonEnvelope = true;

    use PromptsSafely;

    protected $signature = 'laraslice:audit:prune 
                            {--days= : Days of audit records to retain (default: the audit.retention_days setting, else config)}
                            {--slice= : Optional slice filter to prune}
                            {--force : Force pruning without confirmation} {--json : Emit one JSON object instead of text}';

    protected $description = 'Prune old enterprise audit log records to optimize database performance';

    public function handle(): int
    {
        if ($this->option('days') !== null) {
            $days = (int) $this->option('days');
        } else {
            $dbDays = SchemaCache::hasTable('settings')
                ? DB::table('settings')->where('key', 'audit.retention_days')->value('value')
                : null;
            $configDays = config('laraslice.audit.retention_days', null);
            $days = $dbDays ? (int) $dbDays : ($configDays !== null ? (int) $configDays : 0);
        }
        if ($days < 1) {
            $this->error('The --days option must be at least 1.');

            return self::FAILURE;
        }

        $cutoff = now()->subDays($days);
        $slice = $this->option('slice');

        $query = DB::table(AuditLogger::TABLE_NAME)
            ->where('created_at', '<', $cutoff);

        if ($slice) {
            $query->where('slice', $slice);
        }

        // Chained local entries must never be deleted by this legacy
        // command: it would break the hash chain and record nothing.
        // Declared-retention pruning is slice:audit-prune (audited).
        $chained = (clone $query)->where('origin', 'local')->whereNotNull('entry_hash')->count();
        if ($chained > 0) {
            $this->error("Refusing to prune {$chained} hash-chained audit entries. Use slice:audit-prune (declared retention, audited).");

            return self::FAILURE;
        }

        $count = (clone $query)->count();

        if ($count === 0) {
            $this->info("No audit logs older than {$days} days found to prune.");

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->safeConfirm("Are you sure you want to permanently delete {$count} audit records older than {$cutoff->toDateTimeString()}?")) {
            $this->warn('Pruning aborted.');

            return self::SUCCESS;
        }

        $this->info("Pruning {$count} audit log records...");

        $deletedTotal = 0;
        do {
            $deleted = DB::table(AuditLogger::TABLE_NAME)
                ->where('created_at', '<', $cutoff)
                ->when($slice, fn ($q) => $q->where('slice', $slice))
                ->limit(1000)
                ->delete();

            $deletedTotal += $deleted;
            $this->output->write('.');
        } while ($deleted > 0);

        $this->newLine();
        $this->info("Successfully pruned {$deletedTotal} old audit log records.");

        return self::SUCCESS;
    }
}
