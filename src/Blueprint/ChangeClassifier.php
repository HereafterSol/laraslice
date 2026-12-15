<?php

declare(strict_types=1);

namespace LaraSlice\Blueprint;

/**
 * Change classification for plan → apply (Phase 1 item 1,
 * Decisions 8/13). Every plan carries a classification that
 * drives apply policy:
 *
 *   additive     a brand-new slice, or no effective change to
 *                an existing one. Applies freely.
 *   altering     an existing slice changes in place (fields or
 *                models added, relations changed). Applies with
 *                the normal reviewed-plan flow.
 *   destructive  something is REMOVED or narrowed: a model or
 *                field disappears, a field's storage type
 *                changes, or a field becomes required without a
 *                default. Apply demands a typed confirmation
 *                (the slice name, typed exactly) on top of the
 *                reviewed plan — enforced in BlueprintApplier.
 *
 * The comparison is blueprint-vs-existing-manifest, model by
 * model (matched by table), field by field (matched by handle).
 * Row counts for affected existing tables are included when a
 * counter is supplied, so a reviewer sees the blast radius.
 */
final class ChangeClassifier
{
    public const ADDITIVE = 'additive';

    public const ALTERING = 'altering';

    public const DESTRUCTIVE = 'destructive';

    /**
     * @param  array<string, mixed>  $blueprint  validated blueprint
     * @param  array<string, mixed>|null  $existingManifest  parsed slice.yaml of the target, when it exists
     * @param  null|callable(string): ?int  $rowCounter  row count for a table, when a database is reachable
     * @return array{class: string, reasons: list<string>, removed_models: list<string>, removed_fields: list<string>, row_counts: array<string, int>}
     */
    public static function classify(array $blueprint, ?array $existingManifest, ?callable $rowCounter = null): array
    {
        $result = [
            'class' => self::ADDITIVE,
            'reasons' => [],
            'removed_models' => [],
            'removed_fields' => [],
            'row_counts' => [],
        ];
        if ($existingManifest === null) {
            $result['reasons'][] = 'New slice: nothing exists at the destination yet.';

            return $result;
        }

        $existingModels = [];
        foreach ($existingManifest['models'] ?? [] as $model) {
            if (is_array($model) && isset($model['table'])) {
                $existingModels[(string) $model['table']] = $model;
            }
        }
        $blueprintTables = [];
        $destructive = false;
        $altering = false;

        foreach ($blueprint['models'] ?? [] as $model) {
            $table = (string) ($model['table'] ?? '');
            $blueprintTables[$table] = true;
            $existing = $existingModels[$table] ?? null;
            if ($existing === null) {
                $altering = true;
                $result['reasons'][] = "Model added: table '{$table}' will be created on an existing slice.";

                continue;
            }
            $existingFields = [];
            foreach ($existing['fields'] ?? [] as $field) {
                if (is_array($field) && isset($field['handle'])) {
                    $existingFields[(string) $field['handle']] = $field;
                }
            }
            foreach ($model['fields'] ?? [] as $field) {
                $handle = (string) ($field['handle'] ?? '');
                $old = $existingFields[$handle] ?? null;
                if ($old === null) {
                    $altering = true;
                    $result['reasons'][] = "Field added: '{$table}.{$handle}'.";

                    continue;
                }
                $oldType = (string) ($old['type'] ?? '');
                $newType = (string) ($field['type'] ?? '');
                if ($oldType !== '' && $newType !== '' && $oldType !== $newType) {
                    $destructive = true;
                    $result['reasons'][] = "Field type changed: '{$table}.{$handle}' {$oldType} → {$newType} (existing data may not survive the change).";
                }
                $wasRequired = ($old['required'] ?? false) === true || ($old['nullable'] ?? true) === false;
                $nowRequired = ($field['required'] ?? false) === true;
                if (! $wasRequired && $nowRequired && ($field['default'] ?? null) === null) {
                    $destructive = true;
                    $result['reasons'][] = "Field becomes required without a default: '{$table}.{$handle}' (existing rows would violate it).";
                }
                unset($existingFields[$handle]);
            }
            foreach (array_keys($existingFields) as $removedField) {
                $destructive = true;
                $result['removed_fields'][] = "{$table}.{$removedField}";
                $result['reasons'][] = "Field removed: '{$table}.{$removedField}' (its column and data will be dropped on regeneration).";
            }
            if ($rowCounter !== null) {
                $count = $rowCounter($table);
                if ($count !== null) {
                    $result['row_counts'][$table] = $count;
                }
            }
        }
        foreach (array_keys($existingModels) as $table) {
            if (! isset($blueprintTables[$table])) {
                $destructive = true;
                $result['removed_models'][] = $table;
                $result['reasons'][] = "Model removed: table '{$table}' is no longer declared.";
                if ($rowCounter !== null) {
                    $count = $rowCounter($table);
                    if ($count !== null) {
                        $result['row_counts'][$table] = $count;
                    }
                }
            }
        }

        $result['class'] = $destructive ? self::DESTRUCTIVE : ($altering ? self::ALTERING : self::ADDITIVE);
        if ($result['class'] === self::ADDITIVE) {
            $result['reasons'][] = 'Existing slice: the blueprint matches the installed declaration.';
        }

        return $result;
    }
}
