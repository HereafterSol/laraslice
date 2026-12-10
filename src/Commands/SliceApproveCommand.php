<?php

declare(strict_types=1);

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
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
    protected $signature = 'slice:approve {id : The proposal id} {--reject : Reject instead of approving}';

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
