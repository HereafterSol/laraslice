<?php

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\Core\Discovery\SliceManager;
use LaraSlice\Validation\SliceYamlValidator;

class SliceValidateCommand extends Command
{
    use JsonOutput;

    protected $signature = 'slice:validate
                            {path? : Path to a slice.yaml (omit with --all)}
                            {--all : Validate every discovered slice manifest}
                            {--schema= : Override path to slice-v0.1.json} {--format=text : Output format: text or json} {--json : Emit one JSON object instead of text}';

    protected $description = 'Validate slice YAML/JSON against Slice YAML v0.1 (closed formatters & field types)';

    public function handle(SliceYamlValidator $validator, SliceManager $manager): int
    {
        $this->beginJson();
        $path = $this->argument('path');
        $all = (bool) $this->option('all');

        if (! $all && ($path === null || $path === '')) {
            if ($this->wantsJson()) {
                return $this->codedError('E_INPUT_REQUIRED', 'Provide a path or use --all.', self::FAILURE);
            }
            $this->error('Provide a path or use --all.');
            $this->line('  php artisan slice:validate path/to/slice.yaml');
            $this->line('  php artisan slice:validate --all');

            return self::FAILURE;
        }

        $schema = $validator->schemaPath();
        if (! $this->wantsJson() && is_file($schema)) {
            $this->line('<fg=gray>Schema:</> '.$schema);
        }

        $targets = [];
        if ($all) {
            $manager->discover(true); // entry point: operate on the slices as they are on disk now, not a boot-time registry
            foreach ($manager->getAllSlices() as $slice) {
                $yaml = $slice->path.DIRECTORY_SEPARATOR.'slice.yaml';
                $json = $slice->path.DIRECTORY_SEPARATOR.'slice.yaml';
                if (is_file($yaml)) {
                    $targets[$slice->name] = $yaml;
                } elseif (is_file($json)) {
                    $targets[$slice->name] = $json;
                }
            }
            if ($targets === []) {
                if ($this->wantsJson()) {
                    return $this->emitJson(['success' => true, 'results' => [], 'passed' => 0, 'failed' => 0]);
                }
                $this->warn('No slice manifests found.');

                return self::SUCCESS;
            }
        } else {
            $targets[basename(dirname((string) $path))] = (string) $path;
        }

        $failed = 0;
        $passed = 0;
        $results = [];
        foreach ($targets as $label => $file) {
            $errors = $validator->validateFile($file);
            $results[] = ['slice' => $label, 'file' => $file, 'valid' => $errors === [], 'errors' => array_values($errors)];
            if ($errors === []) {
                if (! $this->wantsJson()) {
                    $this->line("<fg=green>PASS</> {$label}  <fg=gray>{$file}</>");
                }
                $passed++;
            } else {
                if (! $this->wantsJson()) {
                    $this->line("<fg=red>FAIL</> {$label}  <fg=gray>{$file}</>");
                    foreach ($errors as $err) {
                        $p = $err['path'] !== '' ? $err['path'].': ' : '';
                        $this->line("  <fg=red>•</> {$p}{$err['message']}");
                    }
                }
                $failed++;
            }
        }

        if ($this->wantsJson()) {
            return $this->emitJson(['success' => $failed === 0, 'results' => $results, 'passed' => $passed, 'failed' => $failed], $failed > 0 ? self::FAILURE : self::SUCCESS);
        }

        $this->newLine();
        $this->info("Validated {$passed} passed, {$failed} failed.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
