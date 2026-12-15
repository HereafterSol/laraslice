<?php

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\Slices\Workflows\Services\SlaEscalationManager;

class WorkflowSlaCheckCommand extends Command
{
    use JsonOutput;

    /** Round 2 WS4: --json emits the generic envelope (see JsonOutput). */
    protected bool $jsonEnvelope = true;

    protected $signature = 'workflow:sla-check {--notify : Dispatch notifications to assigned supervisors} {--json : Emit one JSON object instead of text}';

    protected $description = 'Scan active entities across all workflows for SLA breaches and escalations';

    public function handle(SlaEscalationManager $manager): int
    {
        $this->info('Scanning active workflow entities for SLA thresholds...');

        $breached = $manager->scanBreachedEntities();

        if (empty($breached)) {
            $this->info('✓ All active workflows are operating within SLA deadlines. No breaches detected.');

            return 0;
        }

        $this->warn('⚠ Found '.count($breached).' SLA breach(es) requiring attention!');

        $rows = array_map(function ($b) {
            return [
                $b['workflow'],
                class_basename($b['entity_type']).' #'.$b['entity_id'],
                $b['state'],
                $b['sla_hours'].'h',
                $b['breached_by_hours'].'h overdue',
            ];
        }, $breached);

        $this->table(['Workflow', 'Entity', 'Current State', 'SLA Limit', 'Breach Time'], $rows);

        return 0;
    }
}
