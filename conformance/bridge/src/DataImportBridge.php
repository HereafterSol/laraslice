<?php

/**
 * DataImportBridge — the Data Import slice of the LaraSlice
 * conformance bridge: a faithful PHP port of run_dataimport in
 * the standard's reference runtime (reference_runtime.py). The
 * whole world (target records, actors) is written through to
 * the SQL store and reloaded after seeding and after every
 * step, so observations are computed over persisted state.
 */

declare(strict_types=1);

namespace LaraSlice\Bridge;

use stdClass;

final class DataImportBridge
{
    private const DEFINITIONS = [
        'users_import' => [
            'name' => 'users_import', 'target' => 'users',
            'fields' => ['name', 'email', 'password', 'status'],
            'mapping' => [
                'Name' => ['field' => 'name', 'transform' => 'trim'],
                'Email' => ['field' => 'email', 'transform' => 'lower'],
                'Password' => ['field' => 'password', 'transform' => 'hash-verifier'],
                'Status' => ['field' => 'status', 'transform' => 'trim'],
            ],
            'natural_key' => ['email'], 'mode' => 'skip',
            'required' => ['name', 'email'], 'verifier_fields' => ['password'],
        ],
        'contacts_import' => [
            'name' => 'contacts_import', 'target' => 'contacts',
            'fields' => ['name', 'email', 'age', 'joined'],
            'mapping' => [
                'Name' => ['field' => 'name', 'transform' => 'trim'],
                'Email' => ['field' => 'email', 'transform' => 'lower'],
                'Age' => ['field' => 'age', 'transform' => 'int'],
                'Joined' => ['field' => 'joined', 'transform' => 'date'],
            ],
            'natural_key' => ['email'], 'mode' => 'update',
            'required' => ['name', 'email'], 'verifier_fields' => [],
        ],
    ];

    private const TRANSFORMS = ['trim', 'lower', 'int', 'date', 'hash-verifier'];

    private const MAX_FILE_BYTES = 5242880;

    /** @var array<string, mixed> */
    private array $world;

    private $persist;

    public static function sanitize(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }
        if ($value[0] === "\t" || $value[0] === "\r") {
            return "'".$value;
        }
        $trimmed = ltrim($value);
        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@'], true)) {
            return "'".$value;
        }

        return $value;
    }

    public static function meetsFloor(mixed $verifier): bool
    {
        if (! is_string($verifier)) {
            return false;
        }
        $v = trim($verifier);
        if (preg_match('/^\$2[aby]\$(\d{2})\$/', $v, $m)) {
            return (int) $m[1] >= 12;
        }
        if (preg_match('/^\$argon2id\$v=\d+\$m=(\d+),t=(\d+),p=(\d+)\$/', $v, $m)) {
            foreach ([[47104, 1, 1], [19456, 2, 1], [12288, 3, 1], [9216, 4, 1], [7168, 5, 1]] as $min) {
                if ((int) $m[1] >= $min[0] && (int) $m[2] >= $min[1] && (int) $m[3] >= $min[2]) {
                    return true;
                }
            }

            return false;
        }

        return false;
    }

    public static function validDate(mixed $value): bool
    {
        if (! is_string($value)) {
            return false;
        }
        $parts = explode('-', $value);
        if (count($parts) !== 3 || strlen($parts[0]) !== 4 || strlen($parts[1]) !== 2 || strlen($parts[2]) !== 2) {
            return false;
        }

        return checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0]);
    }

    public function run(array $vector, stdClass $vectorObj, callable $persist): array
    {
        $this->persist = $persist;
        $given = $vector['given'] ?? [];
        $clock = new BridgeClock(is_array($given) ? $given : []);

        $definitions = $given['definitions'] ?? self::DEFINITIONS;
        $actors = $given['actors'] ?? [];
        $records = array_values($given['records'] ?? []);

        $mkWorld = function () use (&$records, &$actors): array {
            return ['records' => $records, 'actors' => $actors];
        };
        $this->world = ($this->persist)($mkWorld());
        $sync = function () use (&$records, &$actors, $mkWorld): void {
            $this->world = ($this->persist)($mkWorld());
            $records = array_values($this->world['records']);
            $actors = $this->world['actors'];
        };
        $sync();

        $writes = 0;
        $firstError = null;
        $report = null;
        $definitionResult = null;

        $fail = function (array $err) use (&$firstError): void {
            if ($firstError === null) {
                $firstError = $err;
            }
        };
        $validateDefinition = static function (array $defn): ?array {
            $fields = $defn['fields'] ?? [];
            foreach (($defn['mapping'] ?? []) as $spec) {
                if (! in_array($spec['field'] ?? null, $fields, true)) {
                    return BridgeCommon::envelope('dataimport.unknown_field', 'validation',
                        'That definition maps to an unknown target field.');
                }
                if (! in_array($spec['transform'] ?? null, self::TRANSFORMS, true)) {
                    return BridgeCommon::envelope('dataimport.unknown_transform', 'validation',
                        'That definition uses an unknown transform.');
                }
            }
            foreach (($defn['natural_key'] ?? []) as $kf) {
                if (! in_array($kf, $fields, true)) {
                    return BridgeCommon::envelope('dataimport.unknown_field', 'validation',
                        "That definition's natural key is not a target field.");
                }
            }

            return null;
        };
        $process = static function (array $defn, array $rows): array {
            $validRecords = [];
            $errors = [];
            foreach ($rows as $row) {
                $line = $row['line'] ?? null;
                $values = $row['values'] ?? [];
                $record = [];
                $rowErrors = [];
                foreach (($defn['mapping'] ?? []) as $col => $spec) {
                    $field = $spec['field'];
                    $transform = $spec['transform'];
                    $value = self::sanitize($values[$col] ?? null);
                    if ($transform === 'trim') {
                        if (is_string($value)) {
                            $value = trim($value);
                        }
                    } elseif ($transform === 'lower') {
                        if (is_string($value)) {
                            $value = strtolower($value);
                        }
                    } elseif ($transform === 'int') {
                        $s = is_scalar($value) ? trim((string) $value) : '';
                        if (! preg_match('/^[+-]?\d+$/', $s)) {
                            $rowErrors[] = ['line' => $line, 'field' => $field, 'code' => 'dataimport.invalid_row'];

                            continue;
                        }
                        $value = (int) $s;
                    } elseif ($transform === 'date') {
                        if (is_string($value)) {
                            $value = trim($value);
                        }
                        if (! self::validDate($value)) {
                            $rowErrors[] = ['line' => $line, 'field' => $field, 'code' => 'dataimport.invalid_row'];

                            continue;
                        }
                    } elseif ($transform === 'hash-verifier') {
                        if ($value !== null && $value !== '' && ! self::meetsFloor($value)) {
                            $rowErrors[] = ['line' => $line, 'field' => $field, 'code' => 'dataimport.verifier_quarantined'];

                            continue;
                        }
                    }
                    $record[$field] = $value;
                }
                foreach (($defn['required'] ?? []) as $req) {
                    if (($record[$req] ?? null) === null || ($record[$req] ?? null) === '') {
                        $found = false;
                        foreach ($rowErrors as $e) {
                            if ($e['field'] === $req) {
                                $found = true;
                                break;
                            }
                        }
                        if (! $found) {
                            $rowErrors[] = ['line' => $line, 'field' => $req, 'code' => 'dataimport.invalid_row'];
                        }
                    }
                }
                $order = array_flip($defn['fields'] ?? []);
                usort($rowErrors, static fn ($a, $b) => ($order[$a['field']] ?? 99) <=> ($order[$b['field']] ?? 99));
                if ($rowErrors !== []) {
                    foreach ($rowErrors as $e) {
                        $errors[] = $e;
                    }
                } else {
                    $validRecords[] = $record;
                }
            }

            return [$validRecords, $errors];
        };

        foreach (($given['steps'] ?? []) as $step) {
            $clock->step($step);
            $op = $step['op'] ?? null;
            $actor = $step['actor'] ?? null;
            $inp = $step['input'] ?? [];
            $gate = function () use ($actor, $fail): bool {
                if (! BridgeCommon::validActorForm($actor)) {
                    $fail(BridgeCommon::envelope('actor.unresolvable', 'unauthenticated',
                        "The operation's actor cannot be resolved."));

                    return false;
                }

                return true;
            };
            if ($op === 'validateDefinition') {
                if (! $gate()) {
                    continue;
                }
                $err = $validateDefinition($inp['definition'] ?? []);
                if ($err !== null) {
                    $fail($err);

                    continue;
                }
                $definitionResult = ['valid' => true];
            } elseif ($op === 'importDryRun' || $op === 'importCommit') {
                if (! $gate()) {
                    continue;
                }
                $defn = $definitions[$inp['definition'] ?? ''] ?? null;
                if ($defn === null) {
                    $fail(BridgeCommon::envelope('dataimport.unknown_field', 'validation',
                        'That import definition does not exist.'));

                    continue;
                }
                $err = $validateDefinition($defn);
                if ($err !== null) {
                    $fail($err);

                    continue;
                }
                if ((int) ($inp['file_bytes'] ?? 0) > self::MAX_FILE_BYTES) {
                    $fail(BridgeCommon::envelope('dataimport.file_too_large', 'validation',
                        'That file exceeds the maximum size.'));

                    continue;
                }
                if ($op === 'importCommit') {
                    $canEdit = is_string($actor) && str_starts_with($actor, 'system:');
                    if (! $canEdit) {
                        $perms = $actors[$actor]['permissions'] ?? null;
                        $canEdit = $perms === null
                            || in_array('dataimport.edit', $perms, true)
                            || in_array('dataimport.*', $perms, true);
                    }
                    if (! $canEdit) {
                        $fail(BridgeCommon::envelope('dataimport.forbidden', 'forbidden',
                            'That actor may not perform this operation.'));

                        continue;
                    }
                }
                [$validRecords, $errors] = $process($defn, $inp['rows'] ?? []);
                $rep = ['total' => count($inp['rows'] ?? []), 'valid' => count($validRecords),
                    'written' => 0, 'skipped' => 0, 'updated' => 0, 'errors' => $errors];
                if ($op === 'importCommit') {
                    $keyFields = $defn['natural_key'] ?? [];
                    $keyOf = static function (array $rec) use ($keyFields): string {
                        $parts = [];
                        foreach ($keyFields as $f) {
                            $parts[] = (string) ($rec[$f] ?? '');
                        }

                        return implode("\x1F", $parts);
                    };
                    $index = [];
                    foreach ($records as $i => $existing) {
                        $index[$keyOf($existing)] = $i;
                    }
                    foreach ($validRecords as $rec) {
                        $k = $keyOf($rec);
                        if (array_key_exists($k, $index)) {
                            if (($defn['mode'] ?? 'skip') === 'update') {
                                $records[$index[$k]] = $rec;
                                $rep['updated']++;
                                $writes++;
                            } else {
                                $rep['skipped']++;
                            }
                        } else {
                            $index[$k] = count($records);
                            $records[] = $rec;
                            $rep['written']++;
                            $writes++;
                        }
                    }
                    $sync();
                }
                $report = $rep;
            } else {
                throw new \RuntimeException("unknown dataimport op: {$op}");
            }
        }

        $result = [];
        if ($definitionResult !== null) {
            $result['definition_result'] = $definitionResult;
        }
        if ($report !== null) {
            $result['report'] = $report;
        }
        $result['records'] = $records;
        $result['records_total'] = count($records);
        $result['writes'] = $writes;
        if ($firstError !== null) {
            $result['error'] = $firstError;
        }

        return $result;
    }
}
