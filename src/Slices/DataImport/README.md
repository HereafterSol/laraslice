# Data Import slice (SliceContract declaration 0.1.0)

Tabular imports (CSV + XLSX) under definitions declared as data
in `config('laraslice.dataimport.definitions')`.

- **Definitions as data** — target, fields, mapping with the
  declared transforms (`trim`, `lower`, `int`, `date`,
  `hash-verifier`), natural key, duplicate mode (`skip` /
  `update`). Validated at definition time
  (`dataimport.unknown_field` / `dataimport.unknown_transform`).
- **Reuse** — B9 `CsvFormulaSanitizer` on every cell on the way
  in; B15 `HashFloor` for verifier columns (below-floor →
  row quarantined with `dataimport.verifier_quarantined`, never
  imported as usable); XLSX read via `XlsxReader` over the
  existing ZipArchive/worksheet stack (no new packages).
- **Dry-run** writes nothing to any target and returns the full
  report; **commit** writes valid rows, skips invalid rows, and
  always reports written/skipped/updated counts. Re-import is
  idempotent under the natural key.
- **Posture** — files on non-public storage, size cap from
  `laraslice.dataimport.max_file_bytes`; permissions
  `dataimport.view` / `dataimport.edit`; gate
  `DataImportGate` default OFF (`LARASLICE_DATAIMPORT_ENABLED`).
- **Audit/history** — `dataimport.started` / `dataimport.dry_run`
  / `dataimport.completed` at true sources; every run recorded
  in `import_runs` (definition, actor stamps, counts, error
  report JSON).
