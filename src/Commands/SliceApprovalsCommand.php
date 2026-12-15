<?php

declare(strict_types=1);

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\Core\Ai\WriteApprovalStore;

/**
 * List pending agent write proposals awaiting out-of-band
 * approval (Decision 13). This terminal is one of the two
 * approval channels — the person at it is, by construction, a
 * different principal from the proposing agent.
 */
class SliceApprovalsCommand extends Command
{
    use JsonOutput;

    protected $signature = 'slice:approvals {--format= : Output format: text (default) or json} {--json : Emit one JSON object instead of text}';

    protected $description = 'List pending AI write proposals awaiting out-of-band approval';

    public function handle(WriteApprovalStore $store): int
    {
        $pending = $store->pending();
        if ($this->wantsJson()) {
            $this->line((string) json_encode(['pending' => $pending], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return 0;
        }
        if ($pending === []) {
            $this->info('No pending write proposals.');

            return 0;
        }
        foreach ($pending as $p) {
            $this->line("{$p['id']}  {$p['tool']}  proposer: {$p['proposer']}  expires: ".gmdate('Y-m-d H:i:s', (int) $p['expires_at']).' UTC');
            $this->line('    args: '.json_encode($p['arguments'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }
        $this->info('Approve with: php artisan slice:approve <id>   (or --reject)');

        return 0;
    }
}
