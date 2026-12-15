<?php

declare(strict_types=1);

namespace LaraSlice\Core\Ai;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use LaraSlice\Blueprint\ApplyJournal;
use LaraSlice\Blueprint\BlueprintApplier;
use LaraSlice\Blueprint\BlueprintLoader;
use LaraSlice\Blueprint\BlueprintPlanner;
use LaraSlice\Blueprint\BlueprintValidator;
use LaraSlice\Blueprint\ChangeClassifier;
use LaraSlice\Core\Audit\AuditLogger;
use Symfony\Component\Yaml\Yaml;

/**
 * The declaration loop for MCP (WS3 / debt L9):
 * validate → draft → diff → plan → apply → undo, over the same
 * blueprint stack the CLI uses (BlueprintValidator / Planner /
 * Applier) — one engine, two seats, no parallel logic.
 *
 * Safety shape:
 *  - validate/draft/diff/plan are read-only and execute
 *    immediately. Draft writes nothing; it returns a blueprint
 *    the caller can validate/plan.
 *  - apply is a WRITE tool: McpServer gates it behind the
 *    existing two-phase out-of-band approval (Decision 13),
 *    and this class additionally requires the exact plan_hash
 *    from declaration_plan (hash-pinned: any change to the
 *    blueprint, target state or classification changes the
 *    hash and the apply refuses). Safe operation class only:
 *    a NEW slice (no conflict), non-DESTRUCTIVE classification,
 *    files only — migrations are never run from MCP.
 *  - undo is likewise two-phase; it removes only the slice
 *    directory the ApplyJournal says the last apply created,
 *    after checking it still lives under slices_path and its
 *    slice.yaml handle still matches the journal.
 *  - apply and undo each write an AuditLogger entry and a
 *    journal transition, so the loop is reconstructable.
 */
final class DeclarationTools
{
    public function __construct(
        private readonly BlueprintLoader $loader = new BlueprintLoader,
        private readonly BlueprintValidator $validator = new BlueprintValidator,
        private readonly BlueprintPlanner $planner = new BlueprintPlanner,
        private readonly ApplyJournal $journal = new ApplyJournal,
    ) {}

    private function slicesPath(): string
    {
        return (string) config('laraslice.slices_path', app_path('Slices'));
    }

    /**
     * Resolve the blueprint from tool arguments: an inline
     * `blueprint` object, a `blueprint_yaml` string, or a
     * `path` inside the application root (never outside it —
     * an MCP caller must not read arbitrary files).
     *
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function resolveBlueprint(array $args): array
    {
        if (isset($args['blueprint']) && is_array($args['blueprint'])) {
            return $args['blueprint'];
        }
        if (isset($args['blueprint_yaml']) && is_string($args['blueprint_yaml']) && trim($args['blueprint_yaml']) !== '') {
            return $this->loader->parse($args['blueprint_yaml'], 'yaml');
        }
        if (isset($args['path']) && is_string($args['path']) && trim($args['path']) !== '') {
            $candidate = str_starts_with($args['path'], DIRECTORY_SEPARATOR)
                ? $args['path']
                : base_path($args['path']);
            $real = realpath($candidate);
            $base = realpath(base_path());
            if ($real === false || $base === false || ! str_starts_with($real, $base.DIRECTORY_SEPARATOR)) {
                throw new \InvalidArgumentException('path must name a blueprint file inside the application root.');
            }

            return $this->loader->load($real);
        }

        throw new \InvalidArgumentException('Provide one of: blueprint (object), blueprint_yaml (string), or path (blueprint file inside the app).');
    }

    /** @param array<string, mixed> $args @return array<string, mixed> */
    public function validate(array $args): array
    {
        try {
            $validated = $this->validator->validate($this->resolveBlueprint($args));
        } catch (\Throwable $e) {
            return ['success' => false, 'valid' => false, 'issues' => [[
                'field' => 'blueprint', 'problem' => $e->getMessage(),
                'expected' => 'A blueprint passing BlueprintValidator (schema_version, name, handle, models with root + fields).',
            ]]];
        }

        return [
            'success' => true,
            'valid' => true,
            'handle' => $validated['handle'],
            'name' => $validated['name'],
            'schema_version' => $validated['schema_version'],
            'models' => array_map(static fn (array $m): array => [
                'handle' => $m['handle'], 'table' => $m['table'],
                'root' => (bool) ($m['root'] ?? false),
                'fields' => array_column($m['fields'] ?? [], 'handle'),
            ], $validated['models']),
        ];
    }

    /**
     * Draft a minimal valid blueprint from a name + fields.
     * Writes nothing; the draft is validated before it is
     * returned, so a draft that comes back is plannable.
     *
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    public function draft(array $args): array
    {
        $name = trim((string) ($args['name'] ?? ''));
        if ($name === '') {
            return ['success' => false, 'error' => 'A slice name is required to draft a blueprint.'];
        }
        $handle = Str::snake(Str::studly($name));
        $fields = [];
        $rawFields = $args['fields'] ?? [['name' => 'name', 'type' => 'string', 'required' => true]];
        if (is_string($rawFields)) {
            $rawFields = array_map(static function (string $part): array {
                [$fieldName, $fieldType] = array_pad(explode(':', trim($part), 2), 2, 'string');

                return ['name' => trim($fieldName), 'type' => trim($fieldType)];
            }, array_filter(array_map('trim', explode(',', $rawFields))));
        }
        foreach ((array) $rawFields as $field) {
            if (! is_array($field) || empty($field['name'])) {
                continue;
            }
            $fieldHandle = Str::snake((string) $field['name']);
            $fields[] = [
                'handle' => $fieldHandle,
                'label' => (string) ($field['label'] ?? Str::headline($fieldHandle)),
                'type' => (string) ($field['type'] ?? 'string'),
                'required' => (bool) ($field['required'] ?? false),
            ];
        }
        if ($fields === []) {
            $fields[] = ['handle' => 'name', 'label' => 'Name', 'type' => 'string', 'required' => true];
        }
        $blueprint = [
            'schema_version' => 1,
            'name' => Str::headline($name),
            'handle' => $handle,
            'description' => (string) ($args['description'] ?? 'Drafted via MCP declaration_draft; review before apply.'),
            'models' => [[
                'handle' => $handle,
                'table' => Str::plural($handle),
                'root' => true,
                'fields' => $fields,
                'relations' => [],
            ]],
        ];
        if (! empty($args['domain']) && is_string($args['domain'])) {
            $blueprint['domain'] = $args['domain'];
        }
        try {
            $validated = $this->validator->validate($blueprint);
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'Draft did not validate: '.$e->getMessage(), 'blueprint' => $blueprint];
        }

        return [
            'success' => true,
            'draft' => true,
            'writes' => 'none — pass this blueprint to declaration_validate / declaration_plan',
            'blueprint' => $validated,
            'blueprint_yaml' => Yaml::dump($validated, 6, 2),
        ];
    }

    /**
     * Structural diff: the proposed blueprint against an
     * `against` blueprint, or against the slice currently
     * installed at the plan target when no `against` is given.
     *
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    public function diff(array $args): array
    {
        try {
            $proposed = $this->validator->validate($this->resolveBlueprint($args));
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
        $plan = $this->planner->plan($proposed, $this->slicesPath());

        $existing = null;
        $againstLabel = 'installed slice at target';
        if (isset($args['against']) && is_array($args['against'])) {
            try {
                $existing = $this->validator->validate($args['against']);
                $againstLabel = 'provided against blueprint';
            } catch (\Throwable $e) {
                return ['success' => false, 'error' => 'against blueprint is invalid: '.$e->getMessage()];
            }
        } elseif (is_file($plan['target'].'/slice.yaml')) {
            try {
                $parsed = Yaml::parseFile($plan['target'].'/slice.yaml');
                $existing = is_array($parsed) ? $parsed : null;
            } catch (\Throwable) {
                $existing = null;
            }
        }

        $entries = $this->structuralDiff($existing, $proposed);

        return [
            'success' => true,
            'handle' => $proposed['handle'],
            'against' => $againstLabel,
            'existing' => $existing !== null,
            'changed' => $entries !== [],
            'classification' => $plan['classification'],
            'entries' => $entries,
        ];
    }

    /** @return list<array{kind: string, path: string, detail: string}> */
    private function structuralDiff(?array $existing, array $proposed): array
    {
        $entries = [];
        $existingModels = [];
        foreach (($existing['models'] ?? []) as $model) {
            if (is_array($model) && isset($model['handle'])) {
                $existingModels[(string) $model['handle']] = $model;
            }
        }
        $proposedHandles = [];
        foreach ($proposed['models'] as $model) {
            $handle = (string) $model['handle'];
            $proposedHandles[] = $handle;
            if (! isset($existingModels[$handle])) {
                $entries[] = ['kind' => 'model_added', 'path' => "models.{$handle}", 'detail' => "Model {$handle} (table {$model['table']}) is new."];

                continue;
            }
            $existingFields = [];
            foreach (($existingModels[$handle]['fields'] ?? []) as $field) {
                if (is_array($field) && isset($field['handle'])) {
                    $existingFields[(string) $field['handle']] = $field;
                }
            }
            $proposedFields = [];
            foreach (($model['fields'] ?? []) as $field) {
                $fieldHandle = (string) $field['handle'];
                $proposedFields[] = $fieldHandle;
                if (! isset($existingFields[$fieldHandle])) {
                    $entries[] = ['kind' => 'field_added', 'path' => "models.{$handle}.fields.{$fieldHandle}", 'detail' => "Field {$fieldHandle} ({$field['type']}) is new."];
                } elseif (($existingFields[$fieldHandle]['type'] ?? null) !== ($field['type'] ?? null)
                    || (bool) ($existingFields[$fieldHandle]['required'] ?? false) !== (bool) ($field['required'] ?? false)) {
                    $entries[] = ['kind' => 'field_changed', 'path' => "models.{$handle}.fields.{$fieldHandle}",
                        'detail' => "Field {$fieldHandle}: type ".($existingFields[$fieldHandle]['type'] ?? '?').' → '.($field['type'] ?? '?')
                            .', required '.((bool) ($existingFields[$fieldHandle]['required'] ?? false) ? 'yes' : 'no')
                            .' → '.((bool) ($field['required'] ?? false) ? 'yes' : 'no').'.'];
                }
            }
            foreach (array_diff(array_keys($existingFields), $proposedFields) as $removed) {
                $entries[] = ['kind' => 'field_removed', 'path' => "models.{$handle}.fields.{$removed}", 'detail' => "Field {$removed} would be removed."];
            }
        }
        foreach (array_diff(array_keys($existingModels), $proposedHandles) as $removed) {
            $entries[] = ['kind' => 'model_removed', 'path' => "models.{$removed}", 'detail' => "Model {$removed} would be removed."];
        }

        return $entries;
    }

    /** @param array<string, mixed> $args @return array<string, mixed> */
    public function plan(array $args): array
    {
        try {
            $blueprint = $this->validator->validate($this->resolveBlueprint($args));
            $plan = $this->planner->plan($blueprint, $this->slicesPath());
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
        $supported = true;
        $supportNote = null;
        try {
            (new BlueprintApplier)->assertSupported($blueprint);
        } catch (\Throwable $e) {
            $supported = false;
            $supportNote = $e->getMessage();
        }

        return [
            'success' => true,
            'plan' => $plan,
            'plan_hash' => $plan['plan_hash'],
            'apply_supported' => $supported,
            'apply_support_note' => $supportNote,
            'next' => 'Review the plan, then call declaration_apply with the same blueprint and plan_hash. '
                .'Apply is two-phase: it first returns a proposal that a different principal must approve out of band.',
        ];
    }

    /**
     * Apply a reviewed plan. Called by McpServer only after the
     * two-phase approval gate has claimed an approved proposal.
     *
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    public function apply(array $args, string $proposer, ?string $proposalId): array
    {
        try {
            $blueprint = $this->validator->validate($this->resolveBlueprint($args));
            $plan = $this->planner->plan($blueprint, $this->slicesPath());
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }

        $providedHash = (string) ($args['plan_hash'] ?? '');
        if ($providedHash === '' || ! hash_equals($plan['plan_hash'], $providedHash)) {
            return ['success' => false, 'error' => 'plan_hash is missing or stale: the blueprint or target changed since the plan was reviewed. '
                .'Call declaration_plan again and apply with its plan_hash.', 'current_plan_hash' => $plan['plan_hash']];
        }
        if ($plan['conflict']) {
            return ['success' => false, 'error' => 'Target already exists ('.$plan['target'].'). MCP apply only creates new slices; '
                .'changing an installed slice goes through the CLI/Studio review path.'];
        }
        if (($plan['classification']['class'] ?? null) === ChangeClassifier::DESTRUCTIVE) {
            return ['success' => false, 'error' => 'Plan is classified DESTRUCTIVE ('.implode(' ', $plan['classification']['reasons'] ?? []).'). '
                .'MCP apply refuses destructive plans; use slice:blueprint:apply with typed confirmation.'];
        }

        try {
            $applier = new BlueprintApplier(static fn (string $table): bool => Schema::hasTable($table));
            $target = $applier->apply($blueprint, $plan, $this->slicesPath(),
                (string) config('laraslice.slices_namespace', 'App\\Slices'));
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }

        $entry = $this->journal->record([
            'source' => 'mcp:declaration_apply',
            'handle' => (string) $blueprint['handle'],
            'name' => (string) $blueprint['name'],
            'target' => $target,
            'plan_hash' => $plan['plan_hash'],
            'proposal_id' => $proposalId,
            'proposer' => $proposer,
            'migrated' => false,
        ]);
        AuditLogger::record([
            'slice' => (string) $blueprint['handle'],
            'action' => 'declaration.apply',
            'actor' => $proposer,
            'entity_type' => 'slice_blueprint',
            'entity_id' => (string) $blueprint['handle'],
            'new_values' => ['target' => $target, 'files' => count($plan['files'])],
            'metadata' => ['plan_hash' => $plan['plan_hash'], 'proposal_id' => $proposalId, 'journal_id' => $entry['id'], 'source' => 'mcp'],
        ]);

        return [
            'success' => true,
            'applied' => true,
            'handle' => $blueprint['handle'],
            'target' => $target,
            'plan_hash' => $plan['plan_hash'],
            'journal_id' => $entry['id'],
            'migrated' => false,
            'next' => 'Files only — migrations were NOT run. Run php artisan migrate (or slice:sync --migrate) deliberately. '
                .'Undo with declaration_undo (two-phase) or php artisan slice:rollback --last-apply --yes.',
        ];
    }

    /**
     * Undo the last journalled apply. Called by McpServer only
     * after the two-phase approval gate has claimed a proposal.
     *
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    public function undo(array $args, string $proposer, ?string $proposalId): array
    {
        return self::undoLastApply($this->journal, $this->slicesPath(), $proposer, $proposalId,
            isset($args['journal_id']) && is_string($args['journal_id']) ? $args['journal_id'] : null);
    }

    /**
     * Shared undo engine for MCP declaration_undo and the CLI
     * slice:rollback command — one implementation, both seats.
     *
     * @return array<string, mixed>
     */
    public static function undoLastApply(ApplyJournal $journal, string $slicesPath, string $actor, ?string $proposalId = null, ?string $journalId = null): array
    {
        $entry = $journal->lastActive();
        if ($entry === null) {
            return ['success' => false, 'error' => 'No journalled apply to undo.'];
        }
        if ($journalId !== null && $journalId !== '' && ! hash_equals((string) $entry['id'], $journalId)) {
            return ['success' => false, 'error' => 'journal_id does not match the last active apply ('.$entry['id'].'). Undo only ever reverses the most recent apply.'];
        }
        if (! empty($entry['migrated'])) {
            return ['success' => false, 'error' => 'The last apply ran migrations; automatic undo would orphan its tables. '
                .'Roll the database back deliberately (php artisan migrate:rollback) and remove '.$entry['target'].' by hand.'];
        }
        $target = (string) $entry['target'];
        $realTarget = realpath($target);
        $realSlices = realpath($slicesPath);
        if ($realTarget === false || $realSlices === false
            || ! str_starts_with($realTarget, $realSlices.DIRECTORY_SEPARATOR)) {
            return ['success' => false, 'error' => 'Journal target is missing or outside the slices path; refusing to delete anything.'];
        }
        $manifest = $realTarget.'/slice.yaml';
        $handleMatches = false;
        if (is_file($manifest)) {
            try {
                $parsed = Yaml::parseFile($manifest);
                $handleMatches = is_array($parsed)
                    && (($parsed['handle'] ?? null) === $entry['handle']
                        || ($parsed['name'] ?? null) === $entry['name']
                        || ($parsed['name'] ?? null) === Str::studly((string) $entry['name'])
                        || basename($realTarget) === Str::studly((string) $entry['name']));
            } catch (\Throwable) {
                $handleMatches = false;
            }
        }
        if (! $handleMatches) {
            return ['success' => false, 'error' => 'The slice.yaml at the journal target does not match the journalled handle; refusing to delete a directory that may no longer be the applied slice.'];
        }

        self::deleteDirectory($realTarget);
        $journal->markUndone((string) $entry['id']);
        AuditLogger::record([
            'slice' => (string) $entry['handle'],
            'action' => 'declaration.undo',
            'actor' => $actor,
            'entity_type' => 'slice_blueprint',
            'entity_id' => (string) $entry['handle'],
            'old_values' => ['target' => $target, 'plan_hash' => $entry['plan_hash']],
            'metadata' => ['proposal_id' => $proposalId, 'journal_id' => $entry['id']],
        ]);

        return [
            'success' => true,
            'undone' => true,
            'handle' => $entry['handle'],
            'removed_target' => $target,
            'journal_id' => $entry['id'],
            'plan_hash' => $entry['plan_hash'],
        ];
    }

    private static function deleteDirectory(string $dir): void
    {
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() && ! $item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }
}
