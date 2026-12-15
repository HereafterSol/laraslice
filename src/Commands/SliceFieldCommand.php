<?php

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\Commands\Concerns\PromptsSafely;
use LaraSlice\Generator\SliceModifier;

class SliceFieldCommand extends Command
{
    use JsonOutput, PromptsSafely;

    protected $signature = 'slice:field 
                            {slice : The target slice name (e.g. Product, User, Invoice)}
                            {field? : Field column name or comma-separated list (e.g. price, "sku:string,stock:integer:default=0")}
                            {type? : Field data type (string, text, integer, decimal, boolean, date, datetime, json, uuid)}
                            {--nullable : Make the field nullable (the default; kept for compatibility)}
                            {--required : Make the field NOT NULL}
                            {--batch : Interactively define multiple fields in a single consolidated migration}
                            {--fields-json= : Non-interactive batch input: JSON array of {name, type, nullable, default}}
                            {--format=text : Output format: text or json}
                            {--migrate : Automatically run migrations after adding the field} {--json : Emit one JSON object instead of text}';

    protected $description = 'Enhance an existing slice with new field(s) in a single consolidated migration (October CMS Builder style)';

    public function handle(): int
    {
        $this->beginJson();
        $slice = $this->argument('slice');
        $field = $this->argument('field');
        $type = $this->argument('type');
        $batch = $this->option('batch');

        $fieldsToAdd = [];

        // 0. Non-interactive batch input (Track B): --fields-json
        $fieldsJson = $this->option('fields-json');
        if (is_string($fieldsJson) && trim($fieldsJson) !== '') {
            $decoded = json_decode($fieldsJson, true);
            if (! is_array($decoded)) {
                return $this->codedError('E_INPUT_INVALID', '--fields-json must be a JSON array of field definitions.');
            }
            foreach ($decoded as $def) {
                if (! is_array($def) || empty($def['name'])) {
                    return $this->codedError('E_INPUT_INVALID', 'Each --fields-json entry needs a name.');
                }
                $fieldsToAdd[] = [
                    'name' => (string) $def['name'],
                    'type' => (string) ($def['type'] ?? 'string'),
                    'nullable' => (bool) ($def['nullable'] ?? true),
                    'default' => $this->castDefault($def['default'] ?? null, (string) ($def['type'] ?? 'string')),
                ];
            }
        }
        // 1. Batch interactive mode
        elseif ($batch) {
            if (! $this->promptable()) {
                return $this->codedError('E_INPUT_REQUIRED', '--batch needs an interactive terminal. Non-interactive callers: pass fields as arguments or use --fields-json.');
            }
            $this->info("🛠️ Batch Schema Builder for Slice [{$slice}] (October CMS Builder Style)");
            $this->line("Add as many columns as you want. When finished, ONE consolidated migration will be generated.\n");

            do {
                $colName = $this->ask('Field column name (leave empty to finish)');
                if (empty($colName)) {
                    break;
                }

                $colType = $this->choice(
                    "Data type for '{$colName}'",
                    ['string', 'text', 'mediumText', 'longText', 'integer', 'bigInteger', 'smallInteger', 'tinyInteger', 'boolean', 'decimal', 'float', 'double', 'date', 'datetime', 'timestamp', 'time', 'json', 'uuid'],
                    0
                );

                $nullable = $this->safeConfirm("Make '{$colName}' nullable?", true);
                $default = $this->ask('Default value (press Enter for none)', null);

                $fieldsToAdd[] = [
                    'name' => $colName,
                    'type' => $colType,
                    'nullable' => $nullable,
                    'default' => $this->castDefault($default, $colType),
                ];

                $this->line("<fg=green>✓</> Added [{$colName}: {$colType}] to batch list. (".count($fieldsToAdd)." field(s) queued)\n");
            } while (true);

            if (empty($fieldsToAdd)) {
                $this->warn('No fields specified. Aborting.');

                return Command::SUCCESS;
            }
        }
        // 2. Comma-separated list passed in argument: "sku:string,stock:integer:default=0,notes:text"
        elseif (! empty($field) && str_contains($field, ',')) {
            $parts = explode(',', $field);
            foreach ($parts as $part) {
                $subParts = explode(':', trim($part));
                $colName = trim($subParts[0]);
                $colType = trim($subParts[1] ?? 'string');
                $nullable = true;
                $default = null;

                for ($i = 2; $i < count($subParts); $i++) {
                    $opt = trim($subParts[$i]);
                    if ($opt === 'not-null' || $opt === 'required') {
                        $nullable = false;
                    } elseif (str_starts_with($opt, 'default=')) {
                        $default = substr($opt, 8);
                    }
                }

                $fieldsToAdd[] = [
                    'name' => $colName,
                    'type' => $colType,
                    'nullable' => $nullable,
                    'default' => $this->castDefault($default, $colType),
                ];
            }
        }
        // 3. Single field mode
        else {
            if (empty($field) && ! $this->promptable()) {
                return $this->codedError('E_INPUT_REQUIRED', 'A field name argument is required in non-interactive mode.');
            }
            if (empty($field)) {
                $field = $this->ask("What field name would you like to add to [{$slice}]? (e.g. price, sku, category)");
                while (empty($field)) {
                    $field = $this->ask('Field name is required');
                }
            }

            if (empty($type) && ! $this->promptable()) {
                $type = 'string';
            }

            if (empty($type)) {
                $type = $this->choice(
                    "Data type for '{$field}'",
                    ['string', 'text', 'mediumText', 'longText', 'integer', 'bigInteger', 'smallInteger', 'tinyInteger', 'boolean', 'decimal', 'float', 'double', 'date', 'datetime', 'timestamp', 'time', 'json', 'uuid'],
                    0
                );
            }

            $fieldsToAdd[] = [
                'name' => $field,
                'type' => $type,
                'nullable' => ! $this->option('required'),
            ];
        }

        $fieldCount = count($fieldsToAdd);
        $this->info("⚡ Applying batch schema evolution ({$fieldCount} column(s)) to Slice [{$slice}]...");

        try {
            $modifier = new SliceModifier;
            $result = $modifier->addFieldsBatch($slice, $fieldsToAdd, 'Developer via CLI');

            $this->line('<fg=green>✓</> Generated <comment>1 consolidated migration</comment>: <comment>'.basename($result['migration']).'</comment>');
            $this->line("<fg=green>✓</> Updated Form and Listing DTOs for all {$fieldCount} field(s)");
            $this->line('<fg=green>✓</> Updated BlatUI Blade Form & Table views');
            $this->line("<fg=green>✓</> Incremented slice version to <comment>v{$result['version']}</comment> in slice.yaml");
            $this->line("<fg=green>✓</> Appended unified version history record: \"{$result['description']}\"");

            if ($this->option('migrate') || $this->safeConfirm('Would you like to run the consolidated migration now?', false)) {
                $this->call('migrate');
                $this->info('✓ Database table updated successfully in a single query pass!');
            } else {
                $this->comment("Reminder: Run 'php artisan migrate' to apply changes to the database.");
            }

            if ($this->wantsJson()) {
                return $this->emitJson(['success' => true, 'slice' => $slice, 'fields' => $fieldsToAdd, 'migration' => basename($result['migration']), 'version' => $result['version']]);
            }

            $this->newLine();
            $this->info("🎉 [{$slice}] slice enhanced with {$fieldCount} field(s) in a single migration!");

            return Command::SUCCESS;
        } catch (\Throwable $e) {
            return $this->codedError('E_FIELD_FAILED', 'Failed to add field(s): '.$e->getMessage(), Command::FAILURE);
        }
    }

    /**
     * Command-line defaults arrive as strings; cast them to the column type.
     */
    private function castDefault(mixed $default, string $type): mixed
    {
        if ($default === null || $default === '') {
            return null;
        }

        return match (strtolower($type)) {
            'integer', 'int', 'biginteger', 'smallinteger', 'tinyinteger', 'unsignedinteger', 'unsignedbiginteger' => is_numeric($default) ? (int) $default : $default,
            'boolean', 'bool' => filter_var($default, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default,
            default => (string) $default,
        };
    }
}
