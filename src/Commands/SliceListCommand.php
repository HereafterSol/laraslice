<?php

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\Core\Discovery\SliceManager;

class SliceListCommand extends Command
{
    use JsonOutput;

    protected $signature = 'slice:list {--domain= : Filter slices by domain group} {--format=text : Output format: text or json} {--json : Emit one JSON object instead of text}';

    protected $description = 'List all discovered modular vertical slices in the application (Domain-grouped)';

    public function handle(SliceManager $manager): int
    {
        $this->beginJson();
        $domainFilter = $this->option('domain');
        // Discovery, not the name-keyed index: two slices may share
        // a name across domains (Settings does), and the name-keyed
        // map silently hides one of them. The Studio inventory and
        // SliceManager::inventorySummary() count from discovery too —
        // one source of truth for "how many slices are installed".
        $slices = $manager->discoveredSlices();

        if (empty($slices)) {
            if ($this->wantsJson()) {
                return $this->emitJson(['success' => true, 'slices' => []]);
            }
            $this->warn("No slices found. Run 'php artisan slice:make {Name}' to create one.");

            return Command::SUCCESS;
        }

        if ($domainFilter) {
            $slices = array_filter($slices, function ($s) use ($domainFilter) {
                $domain = $s->domain ?: ($s->navigation['group'] ?? 'General / Core');

                return strcasecmp($domain, $domainFilter) === 0;
            });

            if (empty($slices)) {
                if ($this->wantsJson()) {
                    return $this->emitJson(['success' => true, 'slices' => []]);
                }
                $this->warn("No slices found in domain [{$domainFilter}].");

                return Command::SUCCESS;
            }
        }

        $rows = [];
        foreach ($slices as $slice) {
            $domain = $slice->domain ?: ($slice->navigation['group'] ?? 'General / Core');
            $models = ! empty($slice->models) ? implode(', ', $slice->models) : '-';

            $rows[] = [
                $slice->name,
                $domain,
                $slice->title,
                $slice->version ?: '1.0.0',
                $slice->active ? '<fg=green>Active</>' : '<fg=red>Disabled</>',
                $models,
                $slice->path,
            ];
        }

        if ($this->wantsJson()) {
            $jsonRows = [];
            foreach ($slices as $slice) {
                $jsonRows[] = [
                    'name' => $slice->name,
                    'domain' => $slice->domain ?: ($slice->navigation['group'] ?? 'General / Core'),
                    'title' => $slice->title,
                    'version' => $slice->version ?: '1.0.0',
                    'active' => (bool) $slice->active,
                    'models' => array_values((array) ($slice->models ?? [])),
                    'path' => $slice->path,
                ];
            }

            return $this->emitJson(['success' => true, 'slices' => $jsonRows]);
        }

        $this->table(['Slice Name', 'Domain', 'Title', 'Version', 'Status', 'Models', 'Location'], $rows);

        return Command::SUCCESS;
    }
}
