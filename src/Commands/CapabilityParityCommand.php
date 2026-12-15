<?php

declare(strict_types=1);

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\Core\Ai\CapabilityParityGenerator;

/**
 * Generate or verify the capability-parity matrix from conformance/surfaces/*.agent-surface.json (Track B).
 */
final class CapabilityParityCommand extends Command
{
    use JsonOutput;

    protected $signature = 'slice:parity
                            {--write : Write regenerated capability-parity-matrix.{md,json}}
                            {--check : Fail if committed matrix files differ from generated output}
                            {--format=text : Output format: text or json} {--json : Emit one JSON object instead of text}';

    protected $description = 'Generate or CI-verify capability-parity-matrix.{md,json} from *.agent-surface.json manifests.';

    public function handle(): int
    {
        $this->beginJson();

        $surfaces = CapabilityParityGenerator::loadSurfaces();
        $matrix = CapabilityParityGenerator::build($surfaces);
        $md = CapabilityParityGenerator::renderMarkdown($matrix);
        $json = CapabilityParityGenerator::renderJson($matrix);

        $mdPath = CapabilityParityGenerator::matrixMarkdownPath();
        $jsonPath = CapabilityParityGenerator::matrixJsonPath();

        if ($this->option('write')) {
            file_put_contents($mdPath, $md);
            file_put_contents($jsonPath, $json);
        }

        $inSync = is_file($mdPath)
            && is_file($jsonPath)
            && hash_equals($md, (string) file_get_contents($mdPath))
            && hash_equals($json, (string) file_get_contents($jsonPath));

        if ($this->wantsJson()) {
            return $this->emitJson([
                'success' => ! $this->option('check') || $inSync,
                'in_sync' => $inSync,
                'surfaces' => array_keys($surfaces),
                'operation_count' => count($matrix['operations'] ?? []),
            ], ($this->option('check') && ! $inSync) ? Command::FAILURE : Command::SUCCESS);
        }

        if ($this->option('check') && ! $inSync) {
            $this->error('Capability parity matrix is out of date with conformance/surfaces/*.agent-surface.json. Run: php artisan slice:parity --write');

            return Command::FAILURE;
        }

        $this->info('Capability parity matrix '.($this->option('write') ? 'written' : 'checked').' cleanly ('.count($matrix['operations'] ?? []).' operations across '.count($surfaces).' surfaces).');

        return Command::SUCCESS;
    }
}
