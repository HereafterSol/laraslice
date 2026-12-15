<?php

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\Slices\Workflows\Models\Workflow;

class WorkflowExportCommand extends Command
{
    use JsonOutput;

    // --json is the alias of --format=json (the workflow object
    // itself is the JSON payload; errors become coded JSON).
    protected $signature = 'workflow:export {slug : The workflow slug (e.g. invoices, support_tickets)} {--format=mermaid : Output format (mermaid, plantuml, json)} {--json : Emit one JSON object instead of text}';

    protected $description = 'Export visual pipeline diagram (Mermaid / PlantUML) for a workflow';

    public function handle(): int
    {
        $slug = $this->argument('slug');
        $format = $this->option('json') ? 'json' : strtolower($this->option('format'));

        $workflow = Workflow::where('slug', $slug)->with(['states', 'transitions'])->first();
        if (! $workflow) {
            return $this->codedError('E_WORKFLOW_NOT_FOUND', "Workflow not found with slug: {$slug}", 1);
        }

        if ($format === 'json') {
            $this->line(json_encode($workflow->toArray(), JSON_PRETTY_PRINT));

            return 0;
        }

        if ($format === 'mermaid') {
            $this->line('```mermaid');
            $this->line('stateDiagram-v2');
            foreach ($workflow->states as $state) {
                if ($state->is_initial) {
                    $this->line("    [*] --> {$state->slug}");
                }
                if ($state->is_terminal) {
                    $this->line("    {$state->slug} --> [*]");
                }
            }

            foreach ($workflow->transitions as $trans) {
                $froms = array_map('trim', explode(',', $trans->from_state_slug));
                foreach ($froms as $from) {
                    $fromName = $from === '*' ? '[*]' : $from;
                    $this->line("    {$fromName} --> {$trans->to_state_slug} : {$trans->label}");
                }
            }
            $this->line('```');

            return 0;
        }

        return $this->codedError('E_FORMAT_UNSUPPORTED', "Unsupported format: {$format}. Choose mermaid or json.", 1);
    }
}
