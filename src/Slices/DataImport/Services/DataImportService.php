<?php

namespace LaraSlice\Slices\DataImport\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use LaraSlice\Core\Audit\AuditLogger;
use LaraSlice\Core\Security\Access;
use LaraSlice\Core\Security\HashFloor;
use LaraSlice\Slices\DataImport\Exceptions\DataImportException;
use LaraSlice\Slices\DataImport\Models\ImportRun;
use LaraSlice\Support\CsvFormulaSanitizer;

/**
 * Data Import core service (DI-R1..DI-R9).
 *
 * REUSE, not rebuild:
 *  - every string cell passes B9's CsvFormulaSanitizer on the
 *    way IN (formula payloads are neutralised in stored data);
 *  - `hash-verifier` columns are judged by B15's HashFloor —
 *    a below-floor / outside-set verifier quarantines the row
 *    (DI-R7) exactly as the brownfield users-import merge
 *    refuses below-floor verifiers a usable import;
 *  - XLSX input is read by XlsxReader over the framework's
 *    existing ZipArchive/worksheet-XML stack (XlsxWriter's
 *    format) — no new packages.
 *
 * Targets: the shipped definitions target the Users slice.
 * Writing goes through the CONFIGURED user model (no
 * cross-slice model import); verifier values are force-filled
 * so the model's `hashed` cast never re-hashes a stored
 * verifier (Hash::isHashed values pass through untouched, and
 * forceFill + a raw attribute set keeps the exact verifier).
 */
class DataImportService
{
    public function __construct(
        protected ImportDefinitionRegistry $definitions,
    ) {}

    public static function actorStamp(Authenticatable $actor): string
    {
        return 'principal:'.$actor->id;
    }

    public static function isPrivileged(?Authenticatable $actor, string $action = 'edit'): bool
    {
        if ($actor === null) {
            return false;
        }

        return Access::isSuperAdmin($actor)
            || Access::isSuperDev($actor)
            || Access::allows($actor, 'dataimport.'.$action)
            || Access::allows($actor, 'dataimport.*');
    }

    /**
     * Parse an uploaded file into line-numbered rows.
     * Line 1 is the header; the first data row is line 2.
     *
     * @return list<array{line: int, values: array<string, mixed>}>
     *
     * @throws DataImportException file_too_large / invalid_input
     */
    public function parseFile(UploadedFile $file): array
    {
        $maxBytes = (int) config('laraslice.dataimport.max_file_bytes', 5242880);
        if ((int) ($file->getSize() ?: 0) > $maxBytes) {
            throw DataImportException::validation('dataimport.file_too_large', 'That file exceeds the maximum size.');
        }
        $ext = strtolower((string) $file->getClientOriginalExtension());
        if ($ext === 'csv') {
            $rows = $this->parseCsv((string) $file->getRealPath());
        } elseif ($ext === 'xlsx') {
            $rows = [];
            foreach (XlsxReader::read((string) $file->getRealPath()) as $i => $values) {
                $rows[] = ['line' => $i + 2, 'values' => $values];
            }
        } else {
            throw DataImportException::validation('dataimport.invalid_input', 'Only CSV and XLSX files can be imported.');
        }

        return $rows;
    }

    /**
     * @return list<array{line: int, values: array<string, mixed>}>
     */
    public function parseCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw DataImportException::validation('dataimport.invalid_input', 'That file cannot be read.');
        }
        $headers = fgetcsv($handle);
        if ($headers === false) {
            fclose($handle);

            return [];
        }
        $headers = array_map(fn ($h) => trim((string) $h), $headers);
        $rows = [];
        $line = 1;
        while (($cells = fgetcsv($handle)) !== false) {
            $line++;
            if ($cells === [null] || $cells === []) {
                continue;
            }
            $values = [];
            foreach ($headers as $i => $header) {
                $values[$header] = $cells[$i] ?? null;
            }
            $rows[] = ['line' => $line, 'values' => $values];
        }
        fclose($handle);

        return $rows;
    }

    /**
     * Validate + transform rows WITHOUT writing (the shared
     * core of dry-run and commit).
     *
     * @param  array<string, mixed>  $definition
     * @param  list<array{line: int, values: array<string, mixed>}>  $rows
     * @return array{valid: list<array<string, mixed>>, errors: list<array{line: int, field: string, code: string}>}
     */
    public function processRows(array $definition, array $rows): array
    {
        $valid = [];
        $errors = [];
        foreach ($rows as $row) {
            $record = [];
            $rowErrors = [];
            foreach ((array) $definition['mapping'] as $column => $spec) {
                $field = $spec['field'];
                $transform = $spec['transform'];
                // B9: sanitise EVERY cell on the way in.
                $value = CsvFormulaSanitizer::sanitize($row['values'][$column] ?? null);
                switch ($transform) {
                    case 'trim':
                        if (is_string($value)) {
                            $value = trim($value);
                        }
                        break;
                    case 'lower':
                        if (is_string($value)) {
                            $value = strtolower($value);
                        }
                        break;
                    case 'int':
                        $s = is_scalar($value) ? trim((string) $value) : '';
                        if (! preg_match('/^[+-]?\d+$/', $s)) {
                            $rowErrors[] = ['line' => $row['line'], 'field' => $field, 'code' => 'dataimport.invalid_row'];

                            continue 2;
                        }
                        $value = (int) $s;
                        break;
                    case 'date':
                        if (is_string($value)) {
                            $value = trim($value);
                        }
                        $parts = is_string($value) ? explode('-', $value) : [];
                        if (count($parts) !== 3 || ! checkdate((int) ($parts[1] ?? 0), (int) ($parts[2] ?? 0), (int) ($parts[0] ?? 0))) {
                            $rowErrors[] = ['line' => $row['line'], 'field' => $field, 'code' => 'dataimport.invalid_row'];

                            continue 2;
                        }
                        break;
                    case 'hash-verifier':
                        // B15: below-floor verifiers are quarantined,
                        // never imported as usable credentials.
                        if ($value !== null && $value !== '' && ! HashFloor::judge((string) $value)['meets_floor']) {
                            $rowErrors[] = ['line' => $row['line'], 'field' => $field, 'code' => 'dataimport.verifier_quarantined'];

                            continue 2;
                        }
                        break;
                }
                $record[$field] = $value;
            }
            foreach ((array) ($definition['required'] ?? []) as $required) {
                if (($record[$required] ?? null) === null || ($record[$required] ?? null) === '') {
                    $already = false;
                    foreach ($rowErrors as $e) {
                        if ($e['field'] === $required) {
                            $already = true;
                            break;
                        }
                    }
                    if (! $already) {
                        $rowErrors[] = ['line' => $row['line'], 'field' => $required, 'code' => 'dataimport.invalid_row'];
                    }
                }
            }
            if ($rowErrors !== []) {
                foreach ($rowErrors as $e) {
                    $errors[] = $e;
                }
            } else {
                $valid[] = $record;
            }
        }

        return ['valid' => $valid, 'errors' => $errors];
    }

    /**
     * DRY-RUN (DI-R4): full parse + validation, NOTHING written
     * to any target — only the import_runs history row and the
     * distinguishing `dataimport.dry_run` audit entry.
     *
     * @param  list<array{line: int, values: array<string, mixed>}>  $rows
     * @return array<string, mixed> the report
     */
    public function dryRun(string $definitionName, array $rows, Authenticatable $actor): array
    {
        $definition = $this->definitions->get($definitionName);
        $processed = $this->processRows($definition, $rows);
        $report = [
            'total' => count($rows),
            'valid' => count($processed['valid']),
            'written' => 0,
            'skipped' => 0,
            'updated' => 0,
            'errors' => $processed['errors'],
        ];
        $run = $this->recordRun($definitionName, 'dry_run', $report, $actor);
        AuditLogger::record([
            'slice' => 'dataimport',
            'action' => 'dataimport.dry_run',
            'actor_id' => $actor->id,
            'entity_type' => 'import_run',
            'entity_id' => $run->id,
            'metadata' => ['definition' => $definitionName, 'total' => $report['total'], 'valid' => $report['valid'], 'errors' => count($report['errors'])],
        ]);

        return $report + ['run_id' => $run->id];
    }

    /**
     * COMMIT (DI-R5/R8): valid rows written under the natural
     * key + declared duplicate mode; invalid rows skipped and
     * reported. The result always states written/skipped.
     *
     * @param  list<array{line: int, values: array<string, mixed>}>  $rows
     * @return array<string, mixed> the report
     *
     * @throws DataImportException forbidden for a view-only actor
     */
    public function commit(string $definitionName, array $rows, Authenticatable $actor): array
    {
        if (! self::isPrivileged($actor, 'edit')) {
            throw DataImportException::forbidden('dataimport.forbidden', 'That actor may not perform this operation.');
        }
        $definition = $this->definitions->get($definitionName);
        AuditLogger::record([
            'slice' => 'dataimport',
            'action' => 'dataimport.started',
            'actor_id' => $actor->id,
            'entity_type' => 'import_definition',
            'entity_id' => null,
            'metadata' => ['definition' => $definitionName, 'total' => count($rows)],
        ]);
        $processed = $this->processRows($definition, $rows);
        $report = [
            'total' => count($rows),
            'valid' => count($processed['valid']),
            'written' => 0,
            'skipped' => 0,
            'updated' => 0,
            'errors' => $processed['errors'],
        ];
        DB::transaction(function () use ($definition, $processed, $actor, &$report) {
            foreach ($processed['valid'] as $record) {
                $outcome = $this->writeRecord($definition, $record, $actor);
                $report[$outcome]++;
            }
        });
        $run = $this->recordRun($definitionName, 'commit', $report, $actor);
        AuditLogger::record([
            'slice' => 'dataimport',
            'action' => 'dataimport.completed',
            'actor_id' => $actor->id,
            'entity_type' => 'import_run',
            'entity_id' => $run->id,
            'metadata' => ['definition' => $definitionName, 'total' => $report['total'], 'written' => $report['written'], 'skipped' => $report['skipped'], 'updated' => $report['updated'], 'errors' => count($report['errors'])],
        ]);

        return $report + ['run_id' => $run->id];
    }

    /**
     * Write one valid record under the natural key.
     *
     * @param  array<string, mixed>  $definition
     * @param  array<string, mixed>  $record
     * @return string 'written'|'skipped'|'updated'
     */
    protected function writeRecord(array $definition, array $record, Authenticatable $actor): string
    {
        $modelClass = (string) config('auth.providers.users.model');
        $query = $modelClass::query();
        foreach ((array) $definition['natural_key'] as $keyField) {
            $query->where($keyField, $record[$keyField] ?? null);
        }
        $existing = $query->first();
        if ($existing !== null) {
            if (($definition['mode'] ?? 'skip') !== 'update') {
                return 'skipped';
            }
            $this->applyRecord($existing, $definition, $record);
            $existing->save();

            return 'updated';
        }
        $model = new $modelClass;
        $this->applyRecord($model, $definition, $record);
        $model->save();

        return 'written';
    }

    /**
     * Apply a record to a target model. Verifier fields are set
     * as RAW attributes: the value is already a verifier that
     * met the B15 floor, and the target model's `hashed` cast
     * would reject/re-derive it (its configuration check throws
     * when the verifier's parameters differ from the app hasher
     * config — exactly the brownfield case B15 exists for). The
     * stored verifier must remain byte-identical.
     *
     * @param  array<string, mixed>  $definition
     * @param  array<string, mixed>  $record
     */
    protected function applyRecord(object $model, array $definition, array $record): void
    {
        $verifierFields = (array) ($definition['verifier_fields'] ?? []);
        $plain = array_diff_key($record, array_flip($verifierFields));
        $model->forceFill($plain);
        foreach ($verifierFields as $field) {
            if (array_key_exists($field, $record)) {
                $attributes = $model->getAttributes();
                $attributes[$field] = $record[$field];
                $model->setRawAttributes($attributes, false);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $report
     */
    protected function recordRun(string $definitionName, string $mode, array $report, Authenticatable $actor): ImportRun
    {
        $stamp = self::actorStamp($actor);

        return ImportRun::create([
            'definition' => $definitionName,
            'mode' => $mode,
            'total' => $report['total'],
            'valid' => $report['valid'],
            'written' => $report['written'],
            'skipped' => $report['skipped'],
            'updated' => $report['updated'],
            'errors' => $report['errors'],
            'revision' => 1,
            'created_by' => $stamp,
            'updated_by' => $stamp,
        ]);
    }
}
