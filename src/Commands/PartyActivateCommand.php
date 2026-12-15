<?php

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\Slices\Party\Services\PartyActivationService;

/**
 * Declared activation of the Party domain (spec §6): flips the
 * gate (audited), then runs the idempotent, resumable system-actor
 * backfill. `--deactivate` closes the gate again — it never
 * deletes party data.
 */
class PartyActivateCommand extends Command
{
    use JsonOutput;

    /** Round 2 WS4: --json emits the generic envelope (see JsonOutput). */
    protected bool $jsonEnvelope = true;

    protected $signature = 'slice:party-activate
        {--deactivate : Close the Party gate again (data is kept)}
        {--actor= : Actor stamp for the activation record} {--json : Emit one JSON object instead of text}';

    protected $description = 'Activate (or deactivate) the Party identity domain';

    public function handle(): int
    {
        $actor = (string) ($this->option('actor') ?: PartyActivationService::SYSTEM_ACTOR);

        if ($this->option('deactivate')) {
            PartyActivationService::deactivate($actor);
            $this->info('Party domain deactivated. Party data was kept.');

            return self::SUCCESS;
        }

        $result = PartyActivationService::activate($actor);
        $this->info("Party domain activated. Backfilled {$result['backfilled']} parties (cursor {$result['cursor']}).");

        return self::SUCCESS;
    }
}
