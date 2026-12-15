<?php

declare(strict_types=1);

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\Core\Ai\WriteApprovalStore;

/**
 * Approve (or reject) one agent write proposal out of band
 * (Decision 13/16). The approver principal is `cli:<os-user>` —
 * the human at this terminal. The store refuses self-approval
 * and agent approvers, so running this command is a genuine
 * second-principal decision.
 */
class SliceApproveCommand extends Command
{
    use JsonOutput;

    /** Round 2 WS4: --json emits the generic envelope (see JsonOutput). */
    protected bool $jsonEnvelope = true;

    protected $signature = 'slice:approve {id : The proposal id} {--reject : Reject instead of approving} {--json : Emit one JSON object instead of text}';

    protected $description = 'Approve or reject an AI write proposal out of band (different principal)';

    public function handle(WriteApprovalStore $store): int
    {
        $approver = 'cli:'.(getenv('USER') ?: getenv('USERNAME') ?: 'unknown');
        $reject = (bool) $this->option('reject');
        $problem = $store->decide((string) $this->argument('id'), $approver, ! $reject);
        if ($problem !== null) {
            $this->error($problem);

            return 1;
        }
        $this->info(($reject ? 'Rejected' : 'Approved').' by '.$approver.'. The proposing agent may now execute by repeating its call with the proposal_id.');

        return 0;
    }
}
