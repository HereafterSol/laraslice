<?php

declare(strict_types=1);

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use LaraSlice\Blueprint\ApplyJournal;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\Core\Ai\DeclarationTools;

/**
 * slice:rollback (core CLI, WS3): undo the last journalled
 * blueprint apply. Without --yes it only reports what would be
 * removed. An apply that ran migrations refuses automatic
 * undo — the database side is a deliberate migrate:rollback,
 * never a silent file delete.
 */
final class SliceRollbackCommand extends Command
{
    use JsonOutput;

    protected $signature = 'slice:rollback
                            {--last-apply : Undo the most recent journalled blueprint apply}
                            {--yes : Confirm removing the applied slice directory}
                            {--json : Emit one JSON object instead of text}';

    protected $description = 'Undo the last journalled blueprint apply (files only; migrated applies refuse)';

    public function handle(ApplyJournal $journal): int
    {
        $this->beginJson();
        $entry = $journal->lastActive();
        if ($entry === null) {
            return $this->codedError('E_NOTHING_TO_ROLLBACK', 'No journalled apply to roll back.', self::FAILURE);
        }
        if (! $this->option('last-apply') || ! $this->option('yes')) {
            $payload = ['success' => true, 'dry_run' => true, 'last_apply' => $entry,
                'next' => 'Re-run with --last-apply --yes to remove '.$entry['target'].'.'];
            if ($this->wantsJson()) {
                return $this->emitJson($payload);
            }
            $this->info('Last journalled apply: '.$entry['handle'].' → '.$entry['target'].' (plan '.$entry['plan_hash'].')');
            $this->line($payload['next']);

            return self::SUCCESS;
        }
        $result = DeclarationTools::undoLastApply($journal,
            (string) config('laraslice.slices_path', app_path('Slices')),
            'cli:'.(getenv('USER') ?: getenv('USERNAME') ?: 'unknown'));
        if ($this->wantsJson()) {
            return $this->emitJson($result, ($result['success'] ?? false) ? self::SUCCESS : self::FAILURE);
        }
        if (! ($result['success'] ?? false)) {
            $this->error((string) ($result['error'] ?? 'Rollback failed.'));

            return self::FAILURE;
        }
        $this->info('Rolled back '.$result['handle'].': removed '.$result['removed_target'].'.');

        return self::SUCCESS;
    }
}
