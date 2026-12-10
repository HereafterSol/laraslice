<?php

namespace LaraSlice\Porting;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use LaraSlice\Core\Discovery\SliceManager;
use PDO;
use Throwable;

class SliceDataPortService
{
    /**
     * Framework-owned auth tables. The ETL NEVER wipe+replaces these: doing so
     * destroys the developer's RBAC (super-admin/super-dev roles, studio.*
     * permissions) and locks everyone out of the studios with a 403.
     *
     * Legacy auth data is only imported when setImportAuth(true) is called,
     * and then through normalized merge (never delete).
     */
    protected array $systemAuthTables = ['roles', 'permissions', 'permission_role', 'role_user'];

    /**
     * Tables merged by natural key instead of wipe+replace.
     * Format: table => unique key column. Existing rows are never deleted
     * or modified; only missing rows are inserted.
     */
    protected array $mergeTables = ['users' => 'email'];

    /**
     * Columns that reference the users table by convention in the
     * source domains this porter serves (actor/audit keys included).
     * After a port, merged users carry FRESH target ids, so every
     * one of these columns in every imported table must be remapped
     * from source user ids to target user ids by email — otherwise
     * the ported data points at the wrong people (or nobody).
     * Deliberately excluded: client_id (references clients in most
     * domains; where a source uses users-as-clients the operator
     * remaps that one column with the reported map) and employee_id
     * (references employee records, not user accounts).
     */
    protected array $userReferenceColumns = [
        'user_id', 'added_by', 'last_updated_by', 'created_by', 'updated_by',
        'deleted_by', 'edited_by_user', 'approved_by', 'assigned_to',
        'assigned_by', 'owner_id', 'from_user_id', 'to_user_id', 'actor_id',
    ];

    /**
     * Opt-in: import legacy roles/permissions through normalized merge.
     * Default false — auth tables are skipped to protect framework RBAC.
     */
    protected bool $importAuth = false;

    /**
     * Opt into normalized legacy auth import (roles/permissions merged by slug,
     * never deleted). Use when you deliberately want legacy business roles.
     */
    public function setImportAuth(bool $import): self
    {
        $this->importAuth = $import;

        return $this;
    }

    /**
     * Loud, operator-facing warning when a data import ran without the
     * auth opt-in: the legacy auth tables were skipped, so imported
     * users carry NO role assignments — the replica looks complete
     * while every account lacks permissions. Returns null when auth
     * was imported or no auth table was skipped in this run.
     *
     * @param  array<string, mixed>  $results  per-table import results
     */
    public function authSkipWarning(array $results): ?string
    {
        if ($this->importAuth) {
            return null;
        }

        $skipped = [];
        foreach ($results as $table => $result) {
            if (is_array($result) && ($result['status'] ?? null) === 'skipped_system_auth') {
                $skipped[] = (string) $table;
            }
        }

        if ($skipped === []) {
            return null;
        }

        return 'Auth tables skipped ('.implode(', ', $skipped).'): legacy roles/permissions were NOT imported '
            .'because auth import is off. Imported users have no role assignments, so the ported app looks '
            .'complete but every user lacks permissions. Re-run the port with auth import enabled '
            .'(--import-auth — roles/permissions are merged by slug and framework roles are never overwritten) '
            .'to import role assignments.';
    }

    /**
     * Import data for the ported slices (slice-aware).
     * Uses the slice mapping to determine which tables to import,
     * instead of a hardcoded priority list.
     */
    public function importForSlices(
        array $sliceMapping,
        string $sourceConnection = 'laraslice_source',
        ?callable $progressCallback = null
    ): array {
        // Build table list from slice mapping
        $tablesToImport = [];
        foreach ($sliceMapping as $sliceName => $slice) {
            $rootTable = $slice['table'] ?? null;
            if ($rootTable) {
                $tablesToImport[] = $rootTable;
            }
            // Include child/related tables
            foreach ($slice['children'] ?? [] as $child) {
                if (isset($child['table'])) {
                    $tablesToImport[] = $child['table'];
                }
            }
            // Include pivot tables
            foreach ($slice['pivots'] ?? [] as $pivot) {
                $tablesToImport[] = $pivot;
            }
        }
        $tablesToImport = array_values(array_unique($tablesToImport));

        return $this->importTables($tablesToImport, $sourceConnection, $progressCallback);
    }

    /**
     * Stream specific tables from source to target database.
     */
    public function importTables(
        array $tables,
        string $sourceConnection = 'laraslice_source',
        ?callable $progressCallback = null
    ): array {
        $results = [];
        $totalRowsImported = 0;
        $skippedTables = [];

        try {
            $sourceConn = DB::connection($sourceConnection);
            $sourcePdo = $sourceConn->getPdo();
            $driver = $sourceConn->getDriverName();

            // Disable FK constraints (driver-aware)
            Schema::disableForeignKeyConstraints();

            // Get source table list
            $sourceTables = $this->getSourceTableList($sourcePdo, $driver);

            // Report source tables not covered
            foreach ($sourceTables as $st) {
                if (! in_array($st, $tables, true)) {
                    $skippedTables[] = $st;
                }
            }

            foreach ($tables as $table) {
                if (! in_array($table, $sourceTables, true)) {
                    $results[$table] = ['status' => 'not_in_source', 'rows' => 0];

                    continue;
                }

                $targetTable = SlicePortService::targetTableName($table);

                if (! Schema::hasTable($targetTable)) {
                    $results[$table] = ['status' => 'not_in_target', 'rows' => 0, 'target_table' => $targetTable];

                    continue;
                }

                $imported = $this->importSingleTable($table, $targetTable, $sourcePdo, $driver, $progressCallback);
                if ($targetTable !== $table) {
                    $imported['target_table'] = $targetTable;
                }
                $results[$table] = $imported;
                $totalRowsImported += $imported['rows'] ?? 0;
            }

            // Identity remap: merged users received fresh target ids,
            // so imported user references still carry source-space ids.
            // Rewrite them by email before constraints come back on.
            $identityRemap = $this->remapUserIdentities(array_map(fn ($t) => SlicePortService::targetTableName($t), $tables), $sourcePdo, $driver);

            Schema::enableForeignKeyConstraints();

        } catch (Throwable $e) {
            $results['_error'] = $e->getMessage();
        }

        $missingTargetTables = [];
        foreach ($results as $table => $result) {
            if (is_array($result) && ($result['status'] ?? null) === 'not_in_target') {
                $missingTargetTables[] = $result['target_table'] ?? SlicePortService::targetTableName((string) $table);
            }
        }

        // Hash-floor totals across the run (B8 open finding / B11 counts).
        $quarantinedTotal = 0;
        $refusedTotals = [];
        foreach ($results as $result) {
            if (! is_array($result)) {
                continue;
            }
            $quarantinedTotal += (int) ($result['quarantined_verifiers'] ?? 0);
            foreach ((array) ($result['refused_verifiers'] ?? []) as $src => $count) {
                $refusedTotals[$src] = ($refusedTotals[$src] ?? 0) + (int) $count;
            }
        }

        return [
            'results' => $results,
            'total_rows' => $totalRowsImported,
            'quarantined_verifiers' => $quarantinedTotal,
            'refused_verifiers' => $refusedTotals,
            'skipped_tables' => $skippedTables,
            // Tables that could not be imported because the TARGET table
            // does not exist yet (migrations not run) — surfaced loudly,
            // never folded into a silent 0-row "success".
            'missing_target_tables' => array_values(array_unique($missingTargetTables)),
            'tables_imported' => count(array_filter($results, fn ($r) => ($r['rows'] ?? 0) > 0)),
            'identity_remap' => $identityRemap ?? [],
            'auth_warning' => $this->authSkipWarning($results),
            'auth_reconciliation' => $this->reconcileAuthAfterImport(),
        ];
    }

    /**
     * Analyze source seeders and generate slice seeders for reference data.
     * Seeders contain valuable lookup data: currencies, countries, roles, tax rates, etc.
     */
    public function analyzeSeeders(string $sourcePath, array $sliceMapping): array
    {
        $seederDir = $sourcePath.DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'seeders';
        $results = [];

        if (! File::isDirectory($seederDir)) {
            return $results;
        }

        foreach (File::files($seederDir) as $file) {
            $content = $file->getContents();
            $className = $file->getFilenameWithoutExtension();

            // Skip the main DatabaseSeeder (just calls others)
            if ($className === 'DatabaseSeeder') {
                continue;
            }

            // Extract table names from DB::table('xxx')->insert() or Model::create()
            $tables = [];
            if (preg_match_all("/DB::table\(\s*['\"]([^'\"]+)['\"]\s*\)/", $content, $m)) {
                $tables = array_merge($tables, $m[1]);
            }
            if (preg_match_all("/(\w+)::create\s*\(/", $content, $m)) {
                // Model::create — try to infer table from model name
                foreach ($m[1] as $model) {
                    $tables[] = Str::snake(Str::pluralStudly($model));
                }
            }

            $tables = array_values(array_unique($tables));

            // Map to slices
            $mappedSlices = [];
            foreach ($tables as $table) {
                foreach ($sliceMapping as $sliceName => $slice) {
                    if (($slice['table'] ?? '') === $table) {
                        $mappedSlices[] = $sliceName;
                        break;
                    }
                }
            }

            if (! empty($tables)) {
                $results[$className] = [
                    'file' => $file->getFilename(),
                    'tables' => $tables,
                    'slices' => array_values(array_unique($mappedSlices)),
                    'is_reference_data' => $this->isReferenceDataSeeder($className, $tables),
                ];
            }
        }

        return $results;
    }

    /**
     * Check if a seeder contains reference/lookup data (safe to auto-import).
     */
    private function isReferenceDataSeeder(string $className, array $tables): bool
    {
        $referencePatterns = ['currenc', 'countr', 'role', 'permission', 'tax', 'status', 'type', 'setting', 'language', 'timezone'];
        $nameLower = strtolower($className);

        foreach ($referencePatterns as $pattern) {
            if (str_contains($nameLower, $pattern)) {
                return true;
            }
        }

        foreach ($tables as $table) {
            foreach ($referencePatterns as $pattern) {
                if (str_contains(strtolower($table), $pattern)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Get table list from source database (driver-aware).
     */
    private function getSourceTableList($pdo, string $driver): array
    {
        if ($driver === 'mysql') {
            return $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        } elseif ($driver === 'pgsql') {
            return $pdo->query("SELECT tablename FROM pg_tables WHERE schemaname = 'public'")->fetchAll(PDO::FETCH_COLUMN);
        } elseif ($driver === 'sqlite') {
            return $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
        }

        return [];
    }

    /**
     * Build target→source column mapping with alias fallback.
     * Returns [columnMap (target=>source), selectSql].
     */
    private function buildColumnMap(array $sourceColumns, array $targetColumns): array
    {
        $columnAliases = [
            'title' => ['heading', 'name', 'subject', 'label', 'project_name'],
            'name' => ['title', 'heading', 'label', 'project_name'],
            'description' => ['desc', 'details', 'summary', 'notes', 'project_summary'],
            'status' => ['state', 'status_code'],
            'created_at' => ['created_on', 'date_created'],
            'updated_at' => ['updated_on', 'date_modified', 'modified_at'],
            'due_date' => ['deadline', 'due_on'],
            'start_date' => ['started_at', 'begin_date'],
            'amount' => ['total', 'grand_total', 'price'],
        ];
        $columnMap = [];
        $validColumns = [];
        foreach ($targetColumns as $tc) {
            if (in_array($tc, $sourceColumns, true)) {
                $columnMap[$tc] = $tc;
                $validColumns[] = $tc;

                continue;
            }
            foreach ($columnAliases[$tc] ?? [] as $alias) {
                if (in_array($alias, $sourceColumns, true)) {
                    $columnMap[$tc] = $alias;
                    $validColumns[] = $tc;
                    break;
                }
            }
        }
        $selectParts = [];
        foreach ($columnMap as $target => $source) {
            $selectParts[] = $target === $source ? "`{$source}`" : "`{$source}` AS `{$target}`";
        }

        return [$columnMap, $validColumns, implode(', ', $selectParts)];
    }

    /**
     * Import a single table with chunked streaming.
     */
    private function importSingleTable(string $table, string $targetTable, $sourcePdo, string $driver, ?callable $progressCallback): array
    {
        // GUARD: framework auth tables are never wipe+replaced. A blind delete()
        // here destroys super-admin/super-dev roles and studio.* permissions,
        // locking every developer out of the studios (403).
        if (in_array($table, $this->systemAuthTables, true) && ! $this->importAuth) {
            return [
                'status' => 'skipped_system_auth',
                'rows' => 0,
                'note' => 'Framework auth table protected from overwrite. Call setImportAuth(true) to opt into normalized merge.',
            ];
        }

        // Opt-in: normalized legacy auth import (merge, never delete)
        if (in_array($table, $this->systemAuthTables, true) && $this->importAuth) {
            return $this->importNormalizedAuthTable($table, $sourcePdo, $driver, $progressCallback);
        }

        // Merge tables: existing rows are never deleted or modified
        if (isset($this->mergeTables[$table])) {
            return $this->importMergeTable($table, $this->mergeTables[$table], $sourcePdo, $driver, $progressCallback, $targetTable);
        }

        try {
            $countStmt = $sourcePdo->query("SELECT COUNT(*) FROM `{$table}`");
            $rowCount = (int) $countStmt->fetchColumn();

            if ($rowCount === 0) {
                return ['status' => 'empty', 'rows' => 0];
            }

            // Get target columns to prevent inserting into non-existent columns
            $targetColumns = Schema::getColumnListing($targetTable);

            if ($driver === 'mysql') {
                $sourceColumns = $sourcePdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_COLUMN);
            } else {
                // For other drivers, use target columns as-is
                $sourceColumns = $targetColumns;
            }

            [$columnMap, $validColumns, $colsSql] = $this->buildColumnMap($sourceColumns, $targetColumns);

            if (empty($validColumns)) {
                return ['status' => 'no_matching_columns', 'rows' => 0];
            }

            // Clear target table
            DB::table($targetTable)->delete();

            $chunkSize = 250;
            $offset = 0;
            $tableImported = 0;

            while ($offset < $rowCount) {
                $orderBy = in_array('id', $validColumns, true) ? 'ORDER BY `id`' : '';
                $rows = $sourcePdo->query("SELECT {$colsSql} FROM `{$table}` {$orderBy} LIMIT {$chunkSize} OFFSET {$offset}")->fetchAll(PDO::FETCH_ASSOC);

                if (empty($rows)) {
                    break;
                }

                // Sanitize timestamps
                $sanitized = array_map(function ($row) {
                    foreach ($row as $k => $v) {
                        if ($v === '0000-00-00 00:00:00' || $v === '0000-00-00') {
                            $row[$k] = null;
                        }
                    }

                    return $row;
                }, $rows);

                // Fill missing NOT NULL columns with sensible defaults
                // (source may not have all target columns, e.g. tasks.title)
                $targetNotNull = [];
                try {
                    $columns = Schema::getColumns($targetTable);
                    foreach ($columns as $col) {
                        $name = $col['name'] ?? null;
                        if ($name && ! in_array($name, $validColumns, true)) {
                            $nullable = $col['nullable'] ?? true;
                            $default = $col['default'] ?? null;
                            if (! $nullable && $default === null) {
                                $targetNotNull[$name] = $col['type'] ?? 'string';
                            }
                        }
                    }
                } catch (Throwable $e) {
                    // If we can't inspect columns, proceed without defaults
                }
                if (! empty($targetNotNull)) {
                    $sanitized = array_map(function ($row) use ($targetNotNull) {
                        foreach ($targetNotNull as $col => $type) {
                            if (! array_key_exists($col, $row) || $row[$col] === null) {
                                // Sensible defaults by type
                                if (str_contains($type, 'int') || str_contains($type, 'decimal') || str_contains($type, 'float')) {
                                    $row[$col] = 0;
                                } elseif (str_contains($type, 'bool')) {
                                    $row[$col] = false;
                                } else {
                                    $row[$col] = $col === 'title' || $col === 'name' ? 'Imported '.$col : '';
                                }
                            }
                        }

                        return $row;
                    }, $sanitized);
                }

                DB::table($targetTable)->insert($sanitized);
                $tableImported += count($rows);
                $offset += $chunkSize;

                if ($progressCallback) {
                    $progressCallback($table, $tableImported, $rowCount);
                }
            }

            return ['status' => 'imported', 'rows' => $tableImported];

        } catch (Throwable $e) {
            return ['status' => 'error', 'rows' => 0, 'error' => $e->getMessage()];
        }
    }

    /**
     * Legacy: Map of source tables to copy into target database.
     *
     * @deprecated Use importForSlices() with slice mapping instead.
     */
    protected array $priorityTables = [
        // 1. Companies & Core Auth
        'companies',
        'roles',
        'permissions',
        'permission_role',
        'users',
        'role_user',
        'company_addresses',

        // 2. Reference & Taxonomies
        'currencies',
        'currency_format_settings',
        'countries',
        'flags',
        'teams', // Departments
        'designations',

        // 3. CRM & Clients
        'client_details',
        'client_contacts',
        'client_docs',
        'client_notes',
        'lead_pipelines',
        'lead_agents',
        'leads',
        'deals',

        // 4. Human Capital (HR)
        'employee_details',
        'emergency_contacts',
        'employee_docs',
        'employee_shifts',
        'employee_shift_schedules',
        'attendances',
        'leave_types',
        'leaves',
        'employee_leave_quotas',
        'holidays',
        'award_icons',
        'awards',
        'appreciations',

        // 5. Work Management
        'contracts',
        'contract_types',
        'contract_discussions',
        'project_category',
        'project_status_settings',
        'projects',
        'project_members',
        'project_milestones',
        'project_time_logs',
        'project_activity',
        'taskboard_columns',
        'task_category',
        'tasks',
        'task_users',

        // 6. Finance & Billing
        'invoice_settings',
        'invoices',
        'invoice_items',
        'payments',
        'estimates',
        'estimate_items',
        'proposals',
        'credit_notes',
        'credit_note_items',
        'expenses_category',
        'expenses',
        'bank_accounts',
        'bank_transactions',
        'taxes',
        'offline_payment_methods',
        'payment_gateway_credentials',

        // 7. Supply Chain
        'product_category',
        'products',
        'orders',
        'order_items',

        // 8. Service Desk & Communication
        'ticket_groups',
        'ticket_types',
        'ticket_channels',
        'ticket_agent_groups',
        'tickets',
        'ticket_replies',
        'ticket_activities',
        'events',
        'event_attendees',
        'notices',
        'knowledge_bases',
        'users_chat',
        'sticky_notes',

        // 9. Settings
        'smtp_settings',
        'theme_settings',
        'email_notification_settings',
        'push_notification_settings',
        'pusher_settings',
        'slack_settings',
        'gdpr_settings',
        'file_storage_settings',
        'database_backup_cron_settings',
        'database_backups',
        'custom_field_groups',
        'custom_fields',
        'language_settings',
        'module_settings',
        'modules',
        'dashboard_widgets',
    ];

    /**
     * Stream data from source database into target database.
     *
     * @deprecated Use importForSlices() with slice mapping for slice-aware imports.
     * This method now delegates to importTables() using the legacy priority list.
     */
    public function importFromDatabase(
        string $sourceDb = 'erp',
        string $sourceHost = '127.0.0.1',
        int $sourcePort = 3306,
        string $sourceUser = 'root',
        string $sourcePass = '',
        ?callable $progressCallback = null
    ): array {
        // Handle argument order flexibility (host-first vs db-first)
        if ($sourceDb === '127.0.0.1' || $sourceDb === 'localhost') {
            $tempHost = $sourceDb;
            $tempPort = is_numeric($sourceHost) ? (int) $sourceHost : 3306;
            $sourceDb = is_string($sourcePort) ? (string) $sourcePort : 'erp';
            $sourceHost = $tempHost;
            $sourcePort = $tempPort;
        }

        $sourcePdo = new PDO("mysql:host={$sourceHost};port={$sourcePort};dbname={$sourceDb}", $sourceUser, $sourcePass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        $results = [];
        $totalRowsImported = 0;
        $skippedTables = [];
        $missingTargetTables = [];
        $driver = 'mysql';

        try {
            // Disable foreign key constraints in a driver-aware way (works on MySQL, SQLite, PgSQL).
            Schema::disableForeignKeyConstraints();

            $sourceTables = $sourcePdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);

            // Report source tables that are NOT covered by the priority list so
            // "full-data" migrations never silently drop tables.
            foreach ($sourceTables as $st) {
                if (! in_array($st, $this->priorityTables, true)) {
                    $skippedTables[] = $st;
                }
            }

            foreach ($this->priorityTables as $table) {
                if (! in_array($table, $sourceTables, true)) {
                    continue;
                }

                // Check if target table exists (prefixed name when a
                // port table prefix is configured). A missing target is
                // RECORDED, never silently skipped: when scaffolding and
                // data import run in one invocation and migrations have
                // not run yet, every table lands here — the operator must
                // see exactly which tables imported nothing and why.
                $targetTable = SlicePortService::targetTableName($table);
                if (! Schema::hasTable($targetTable)) {
                    $results[$table] = [
                        'status' => 'missing_target_table',
                        'rows' => 0,
                        'target_table' => $targetTable,
                        'note' => 'Target table does not exist — run the target migrations before importing data.',
                    ];
                    $missingTargetTables[] = $targetTable;

                    continue;
                }

                // GUARD: framework auth tables are never wipe+replaced (see importSingleTable).
                if (in_array($table, $this->systemAuthTables, true) && ! $this->importAuth) {
                    $results[$table] = [
                        'status' => 'skipped_system_auth',
                        'rows' => 0,
                        'note' => 'Framework auth table protected from overwrite. Call setImportAuth(true) to opt into normalized merge.',
                    ];

                    continue;
                }

                // Merge tables: delegate to merge logic instead of wipe+replace.
                if (isset($this->mergeTables[$table])) {
                    $results[$table] = $this->importMergeTable($table, $this->mergeTables[$table], $sourcePdo, $driver, $progressCallback);
                    $totalRowsImported += $results[$table]['rows'] ?? 0;

                    continue;
                }

                // Opt-in normalized auth import.
                if (in_array($table, $this->systemAuthTables, true) && $this->importAuth) {
                    $results[$table] = $this->importNormalizedAuthTable($table, $sourcePdo, $driver, $progressCallback);
                    $totalRowsImported += $results[$table]['rows'] ?? 0;

                    continue;
                }

                try {
                    $countStmt = $sourcePdo->query("SELECT COUNT(*) FROM `{$table}`");
                    $rowCount = (int) $countStmt->fetchColumn();

                    if ($rowCount === 0) {
                        $results[$table] = ['status' => 'empty', 'rows' => 0];

                        continue;
                    }

                    // Get target column listing to prevent inserting into non-existent columns
                    $targetColumns = Schema::getColumnListing($targetTable);
                    $sourceColsStmt = $sourcePdo->query("SHOW COLUMNS FROM `{$table}`");
                    $sourceColumns = $sourceColsStmt->fetchAll(PDO::FETCH_COLUMN);
                    $validColumns = array_values(array_intersect($sourceColumns, $targetColumns));

                    if (empty($validColumns)) {
                        $results[$table] = ['status' => 'no_matching_columns', 'rows' => 0];

                        continue;
                    }

                    $colsSql = implode(', ', array_map(fn ($c) => "`{$c}`", $validColumns));

                    // Clear target table before streaming (DELETE avoids FK truncation lock)
                    DB::table($targetTable)->delete();

                    // Chunked read from source and insert into target
                    $chunkSize = 250;
                    $offset = 0;
                    $tableImported = 0;

                    while ($offset < $rowCount) {
                        // ORDER BY keeps chunks deterministic when the table has a primary key.
                        $orderBy = in_array('id', $validColumns, true) ? 'ORDER BY `id`' : '';
                        $rowsStmt = $sourcePdo->query("SELECT {$colsSql} FROM `{$table}` {$orderBy} LIMIT {$chunkSize} OFFSET {$offset}");
                        $rows = $rowsStmt->fetchAll();

                        if (empty($rows)) {
                            break;
                        }

                        // Sanitize row data (fix timestamps / unquoted nulls)
                        $sanitized = array_map(function ($row) {
                            foreach ($row as $k => $v) {
                                if ($v === '0000-00-00 00:00:00' || $v === '0000-00-00') {
                                    $row[$k] = null;
                                }
                            }

                            return $row;
                        }, $rows);

                        DB::table($targetTable)->insertOrIgnore($sanitized);
                        $tableImported += count($rows);
                        $offset += $chunkSize;
                    }

                    $totalRowsImported += $tableImported;
                    $results[$table] = ['status' => 'success', 'rows' => $tableImported];

                    if ($progressCallback) {
                        $progressCallback($table, $tableImported, $rowCount);
                    }
                } catch (Throwable $e) {
                    $results[$table] = ['status' => 'error', 'error' => $e->getMessage()];
                }
            }

            // Identity remap: merged users received fresh target ids, so
            // imported user references still carry source-space ids.
            // Rewrite them by email before constraints come back on.
            // (This path previously never remapped — the logic only ran
            // inside importTables(), which the CLI port flow does not use.)
            $identityRemap = $this->remapUserIdentities(
                array_map(fn ($t) => SlicePortService::targetTableName($t), $this->priorityTables),
                $sourcePdo,
                $driver
            );
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        return [
            'success' => true,
            'tables_imported' => count(array_filter($results, fn ($r) => ($r['status'] ?? '') === 'success')),
            'total_rows' => $totalRowsImported,
            'details' => $results,
            'identity_remap' => $identityRemap ?? [],
            'skipped_tables' => array_values(array_unique($skippedTables)),
            'skipped_tables_note' => 'These source tables are not in the ETL priority list and were not imported. Extend SliceDataPortService::$priorityTables or import them manually.',
            // Tables whose TARGET table did not exist at import time
            // (migrations not yet run). Their rows were NOT imported —
            // callers must surface this list loudly; a 0-row import is
            // never a silent success.
            'missing_target_tables' => array_values(array_unique($missingTargetTables)),
            'auth_warning' => $this->authSkipWarning($results),
            'auth_reconciliation' => $this->reconcileAuthAfterImport(),
        ];
    }

    /**
     * Get source table columns for any driver (mysql, sqlite, pgsql).
     */
    protected function getSourceColumns($sourcePdo, string $driver, string $table): array
    {
        try {
            if ($driver === 'mysql') {
                return $sourcePdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_COLUMN);
            }
            if ($driver === 'sqlite') {
                $cols = [];
                foreach ($sourcePdo->query("PRAGMA table_info(`{$table}`)")->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $cols[] = $row['name'];
                }

                return $cols;
            }
            if ($driver === 'pgsql') {
                $stmt = $sourcePdo->prepare('SELECT column_name FROM information_schema.columns WHERE table_name = ?');
                $stmt->execute([$table]);

                return $stmt->fetchAll(PDO::FETCH_COLUMN);
            }
        } catch (Throwable $e) {
            // fall through
        }

        return [];
    }

    /**
     * Merge a table by natural key: existing rows are never deleted or modified,
     * only missing rows are inserted. Used for `users` so a data port can never
     * wipe the developer's own account.
     */
    protected function importMergeTable(
        string $table,
        string $keyColumn,
        $sourcePdo,
        string $driver,
        ?callable $progressCallback,
        ?string $targetTable = null
    ): array {
        $targetTable = $targetTable ?? $table;
        try {
            $targetColumns = Schema::getColumnListing($targetTable);

            $sourceColumns = $this->getSourceColumns($sourcePdo, $driver, $table);

            $validColumns = array_values(array_intersect($sourceColumns, $targetColumns));

            if (empty($validColumns) || ! in_array($keyColumn, $validColumns, true)) {
                return ['status' => 'no_matching_columns', 'rows' => 0];
            }

            // Never carry over legacy primary keys: let the target assign fresh ids
            // so merged rows can never collide with existing rows.
            $insertColumns = array_values(array_filter($validColumns, fn ($col) => $col !== 'id'));
            $colsSql = implode(', ', array_map(fn ($col) => "`{$col}`", $validColumns));

            $countStmt = $sourcePdo->query("SELECT COUNT(*) FROM `{$table}`");
            $rowCount = (int) $countStmt->fetchColumn();

            $existingKeys = DB::table($targetTable)->pluck($keyColumn)->all();
            $existingLookup = array_flip(array_map('strtolower', array_map('strval', $existingKeys)));

            // Hash-floor enforcement for imported credential verifiers
            // (STANDARD §7.5 introduction paths; P-BROWNFIELD B7–B11).
            // Only the users merge carries password verifiers. The
            // accept-list and sunset are the source's declaration (D2),
            // read from config with fail-closed code defaults: nothing
            // is accept-listed unless declared, and no sunset applies
            // unless declared.
            $enforceHashFloor = $table === 'users' && in_array('password', $insertColumns, true);
            $hashFloorSource = (string) config('laraslice.porting.hash_floor.source', 'default');
            $hashFloorAccept = array_map('strtolower', (array) config(
                "laraslice.porting.hash_floor.sources.{$hashFloorSource}.accept",
                (array) config('laraslice.porting.hash_floor.accept', [])
            ));
            $hashFloorSunset = config(
                "laraslice.porting.hash_floor.sources.{$hashFloorSource}.sunset",
                config('laraslice.porting.hash_floor.sunset')
            );
            if (is_string($hashFloorSunset) && $hashFloorSunset !== '') {
                $hashFloorSunset = date('Y-m-d H:i:s', strtotime($hashFloorSunset));
            }
            // Fail closed: without the quarantine table (migration not
            // run) an accept-listed verifier cannot be quarantined, so
            // it is refused instead of stored as-is.
            $quarantineAvailable = $enforceHashFloor && Schema::hasTable('laraslice_quarantined_verifiers');
            $quarantinedCount = 0;
            $refusedBySource = [];

            $chunkSize = 250;
            $offset = 0;
            $imported = 0;
            $skippedExisting = 0;

            while ($offset < $rowCount) {
                $rows = $sourcePdo->query("SELECT {$colsSql} FROM `{$table}` LIMIT {$chunkSize} OFFSET {$offset}")->fetchAll(PDO::FETCH_ASSOC);
                if (empty($rows)) {
                    break;
                }

                $toInsert = [];
                $toQuarantine = [];
                foreach ($rows as $row) {
                    foreach ($row as $k => $v) {
                        if ($v === '0000-00-00 00:00:00' || $v === '0000-00-00') {
                            $row[$k] = null;
                        }
                    }
                    $key = strtolower((string) ($row[$keyColumn] ?? ''));
                    if ($key === '' || isset($existingLookup[$key])) {
                        $skippedExisting++;

                        continue;
                    }
                    unset($row['id']);
                    $row = array_intersect_key($row, array_flip($insertColumns));

                    if ($enforceHashFloor && isset($row['password']) && is_string($row['password']) && $row['password'] !== '') {
                        $judgement = \LaraSlice\Core\Security\HashFloor::judge($row['password']);
                        if ($judgement['meets_floor']) {
                            // B7: imports as an ordinary credential.
                            $toInsert[] = $row;
                        } elseif ($quarantineAvailable && in_array($judgement['algorithm'], $hashFloorAccept, true)) {
                            // B8: quarantined, verify-only. The legacy
                            // verifier never lands in users.password.
                            $verifier = $row['password'];
                            $row['password'] = \LaraSlice\Core\Security\HashFloor::UNUSABLE_PASSWORD;
                            $toQuarantine[] = ['row' => $row, 'verifier' => $verifier, 'algorithm' => $judgement['algorithm']];
                        } else {
                            // B11: refused at import — the principal
                            // imports without that credential; only the
                            // COUNT per source is ever reported.
                            $row['password'] = \LaraSlice\Core\Security\HashFloor::UNUSABLE_PASSWORD;
                            $refusedBySource[$hashFloorSource] = ($refusedBySource[$hashFloorSource] ?? 0) + 1;
                            $toInsert[] = $row;
                        }
                    } else {
                        $toInsert[] = $row;
                    }
                    $existingLookup[$key] = true;
                }

                if (! empty($toInsert)) {
                    DB::table($targetTable)->insert($toInsert);
                    $imported += count($toInsert);
                }

                foreach ($toQuarantine as $pending) {
                    $newUserId = DB::table($targetTable)->insertGetId($pending['row']);
                    $imported++;
                    DB::table('laraslice_quarantined_verifiers')->insert([
                        'user_id' => $newUserId,
                        'verifier' => $pending['verifier'],
                        'algorithm' => $pending['algorithm'],
                        'source' => $hashFloorSource,
                        'sunset_at' => $hashFloorSunset ?: null,
                        'created_at' => date('Y-m-d H:i:s'),
                    ]);
                    $quarantinedCount++;
                }

                $offset += $chunkSize;
                if ($progressCallback) {
                    $progressCallback($table, $imported, $rowCount);
                }
            }

            return [
                'status' => 'merged',
                'rows' => $imported,
                'skipped_existing' => $skippedExisting,
                // B8: quarantined verifiers are an open finding until
                // none remain. B11: refused verifiers are reported as a
                // COUNT per source — never secret material.
                'quarantined_verifiers' => $quarantinedCount,
                'refused_verifiers' => $refusedBySource,
                'note' => "Merged by {$keyColumn}: {$imported} new rows inserted, {$skippedExisting} existing rows preserved.",
            ];
        } catch (Throwable $e) {
            return ['status' => 'error', 'rows' => 0, 'error' => $e->getMessage()];
        }
    }

    /**
     * Normalized legacy auth import (opt-in via setImportAuth(true)).
     * Legacy roles/permissions are merged by slug — existing framework rows are
     * never deleted or overwritten. Slugs are normalized; reserved slugs
     * (super-admin, super-dev) can never be created from legacy data.
     */
    protected function importNormalizedAuthTable(
        string $table,
        $sourcePdo,
        string $driver,
        ?callable $progressCallback
    ): array {
        try {
            if ($table === 'role_user' || $table === 'permission_role') {
                return $this->importRemappedPivot($table, $sourcePdo, $driver);
            }

            $targetColumns = Schema::getColumnListing($table);
            $hasSlug = in_array('slug', $targetColumns, true);

            $sourceColumns = $this->getSourceColumns($sourcePdo, $driver, $table);

            // Legacy tables often use `name` instead of `slug`
            $nameColumn = null;
            foreach (['slug', 'name', 'display_name'] as $candidate) {
                if (in_array($candidate, $sourceColumns, true)) {
                    $nameColumn = $candidate;
                    break;
                }
            }
            if (! $nameColumn) {
                return ['status' => 'no_matching_columns', 'rows' => 0];
            }

            $reserved = ['super-admin', 'super_admin', 'super-dev', 'super_dev'];
            $rows = $sourcePdo->query("SELECT * FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);

            $imported = 0;
            $skipped = 0;
            $now = date('Y-m-d H:i:s');

            foreach ($rows as $row) {
                $rawName = (string) ($row[$nameColumn] ?? '');
                $slug = Str::slug($rawName);
                if ($slug === '') {
                    $skipped++;

                    continue;
                }
                // Reserved slugs can never be minted from legacy data
                if (in_array($slug, $reserved, true)) {
                    $slug = 'legacy-'.$slug;
                }

                $exists = DB::table($table)->where('slug', $slug)->exists();
                if ($exists) {
                    $skipped++;

                    continue;
                }

                $payload = ['slug' => $slug, 'created_at' => $now, 'updated_at' => $now];
                if (in_array('name', $targetColumns, true)) {
                    $payload['name'] = $row['name'] ?? $row['display_name'] ?? $rawName;
                }
                if (in_array('description', $targetColumns, true) && isset($row['description'])) {
                    $payload['description'] = $row['description'];
                }

                DB::table($table)->insert($payload);
                $imported++;
            }

            return [
                'status' => 'normalized_merge',
                'rows' => $imported,
                'skipped_existing' => $skipped,
                'note' => "Normalized auth merge: {$imported} legacy rows imported as new slugs, {$skipped} skipped (existing/reserved). Framework roles untouched.",
            ];
        } catch (Throwable $e) {
            return ['status' => 'error', 'rows' => 0, 'error' => $e->getMessage()];
        }
    }

    /**
     * Remap legacy pivot rows (role_user, permission_role) onto target ids via
     * natural keys (user email, role/permission slug). Inserts are idempotent.
     */
    protected function importRemappedPivot(string $table, $sourcePdo, string $driver = 'mysql'): array
    {
        try {
            if ($table === 'role_user') {
                $sourceRows = $sourcePdo->query('SELECT user_id, role_id FROM role_user')->fetchAll(PDO::FETCH_ASSOC);

                // Legacy id -> natural key maps from source
                $emailById = [];
                foreach ($sourcePdo->query('SELECT id, email FROM users')->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $emailById[$r['id']] = strtolower((string) $r['email']);
                }
                $roleNameById = [];
                $roleCols = $this->getSourceColumns($sourcePdo, $driver, 'roles');
                $roleNameCol = in_array('name', $roleCols, true) ? 'name' : (in_array('display_name', $roleCols, true) ? 'display_name' : null);
                if ($roleNameCol) {
                    foreach ($sourcePdo->query("SELECT id, `{$roleNameCol}` AS n FROM roles")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                        $roleNameById[$r['id']] = Str::slug((string) $r['n']);
                    }
                }

                // Target natural key -> id maps
                $userIdByEmail = [];
                foreach (DB::table('users')->select('id', 'email')->get() as $u) {
                    $userIdByEmail[strtolower((string) $u->email)] = $u->id;
                }
                $roleIdBySlug = [];
                foreach (DB::table('roles')->select('id', 'slug')->get() as $r) {
                    $roleIdBySlug[(string) $r->slug] = $r->id;
                }

                $linked = 0;
                $unmapped = 0;
                foreach ($sourceRows as $row) {
                    $email = $emailById[$row['user_id']] ?? null;
                    $roleSlug = $roleNameById[$row['role_id']] ?? null;
                    // Legacy 'admin' slug was normalized to 'legacy-admin' on import
                    if ($roleSlug && ! isset($roleIdBySlug[$roleSlug]) && isset($roleIdBySlug['legacy-'.$roleSlug])) {
                        $roleSlug = 'legacy-'.$roleSlug;
                    }
                    $targetUserId = $email ? ($userIdByEmail[$email] ?? null) : null;
                    $targetRoleId = $roleSlug ? ($roleIdBySlug[$roleSlug] ?? null) : null;

                    if (! $targetUserId || ! $targetRoleId) {
                        $unmapped++;

                        continue;
                    }

                    $exists = DB::table('role_user')
                        ->where('user_id', $targetUserId)
                        ->where('role_id', $targetRoleId)
                        ->exists();
                    if (! $exists) {
                        DB::table('role_user')->insert([
                            'user_id' => $targetUserId,
                            'role_id' => $targetRoleId,
                        ]);
                        $linked++;
                    }
                }

                return ['status' => 'remapped', 'rows' => $linked, 'unmapped' => $unmapped,
                    'note' => "role_user remapped via email/slug: {$linked} links created, {$unmapped} unmapped (user or role not present)."];
            }

            // permission_role: carry the legacy grants. Legacy
            // permission names (view_employees) are translated onto
            // framework permission slugs (employee_detail.view) by
            // token evidence against the SEEDED permission set —
            // never invented: a name that does not translate stays
            // unmapped and is reported. Scope: the legacy grant
            // scope is carried FAITHFULLY by type NAME (added /
            // owned / both / all; 'none' rows are skipped) — type
            // ids differ across installs, so ids are never read
            // as meanings (the earlier binary carry did exactly
            // that and inverted none/added on this install).
            $permCols = $this->getSourceColumns($sourcePdo, $driver, 'permission_role');
            $hasType = in_array('permission_type_id', $permCols, true);
            $typeSelect = $hasType ? ', permission_type_id' : '';
            $sourceTypeNameById = [];
            if ($hasType) {
                try {
                    foreach ($sourcePdo->query('SELECT id, name FROM permission_types')->fetchAll(PDO::FETCH_ASSOC) as $t) {
                        $sourceTypeNameById[(int) $t['id']] = strtolower((string) $t['name']);
                    }
                } catch (Throwable) {
                    $sourceTypeNameById = [];
                }
            }
            $targetTypeIdByName = [];
            $targetHasScope = false;
            try {
                $targetHasScope = Schema::hasTable('permission_types')
                    && Schema::hasColumn('permission_role', 'permission_type_id');
                if ($targetHasScope) {
                    foreach (DB::table('permission_types')->select('id', 'name')->get() as $t) {
                        $targetTypeIdByName[strtolower((string) $t->name)] = (int) $t->id;
                    }
                }
            } catch (Throwable) {
                $targetHasScope = false;
            }
            $sourceRows = $sourcePdo->query("SELECT permission_id, role_id{$typeSelect} FROM permission_role")->fetchAll(PDO::FETCH_ASSOC);

            $legacyNameById = [];
            foreach ($sourcePdo->query('SELECT id, name FROM permissions')->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $legacyNameById[(int) $r['id']] = (string) $r['name'];
            }
            $roleSlugById = [];
            $roleCols = $this->getSourceColumns($sourcePdo, $driver, 'roles');
            $roleNameCol = in_array('name', $roleCols, true) ? 'name' : (in_array('display_name', $roleCols, true) ? 'display_name' : null);
            if ($roleNameCol) {
                foreach ($sourcePdo->query("SELECT id, `{$roleNameCol}` AS n FROM roles")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $roleSlugById[(int) $r['id']] = Str::slug((string) $r['n']);
                }
            }
            $targetRoleIdBySlug = [];
            foreach (DB::table('roles')->select('id', 'slug')->get() as $r) {
                $targetRoleIdBySlug[(string) $r->slug] = (int) $r->id;
            }
            $targetPermIdBySlug = [];
            foreach (DB::table('permissions')->select('id', 'slug')->get() as $p) {
                $targetPermIdBySlug[(string) $p->slug] = (int) $p->id;
            }
            // Legacy nouns name source ENTITIES; entities are
            // slices. Build noun => root-base evidence from the
            // discovered manifests (slice name + root table keys).
            $entityBases = [];
            try {
                $manager = app(\LaraSlice\Core\Discovery\SliceManager::class);
                foreach ($manager->getSlices() as $slice) {
                    foreach (($slice->raw['models'] ?? []) as $m) {
                        if (! ($m['root'] ?? false) || empty($m['handle'])) {
                            continue;
                        }
                        $base = Str::snake((string) $m['handle']);
                        // The navigation label is the strongest
                        // key: it is the name users (and legacy
                        // permission nouns) call the entity.
                        $keys = [
                            Str::snake((string) ($slice->raw['navigation']['label'] ?? '')),
                            Str::snake((string) $slice->name),
                            Str::snake((string) ($slice->raw['title'] ?? '')),
                            (string) ($m['table'] ?? ''),
                        ];
                        foreach ($keys as $key) {
                            if ($key === '') {
                                continue;
                            }
                            foreach ([$key, Str::plural($key), Str::singular($key)] as $variant) {
                                if (! isset($entityBases[$variant])) {
                                    $entityBases[$variant] = $base;
                                }
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                $entityBases = [];
            }
            $translation = $this->translateLegacyPermissions(array_values(array_unique($legacyNameById)), array_keys($targetPermIdBySlug), $entityBases);

            $linked = 0;
            $unmappedPerms = [];
            $skippedNone = 0;
            $pendingGrants = [];
            foreach ($sourceRows as $row) {
                $scopeName = 'all';
                if ($hasType) {
                    $scopeName = $sourceTypeNameById[(int) ($row['permission_type_id'] ?? 0)] ?? 'all';
                    if ($scopeName === 'none') {
                        $skippedNone++;

                        continue;
                    }
                }
                $roleSlug = $roleSlugById[(int) $row['role_id']] ?? null;
                if ($roleSlug && ! isset($targetRoleIdBySlug[$roleSlug]) && isset($targetRoleIdBySlug['legacy-'.$roleSlug])) {
                    $roleSlug = 'legacy-'.$roleSlug;
                }
                $legacyName = $legacyNameById[(int) $row['permission_id']] ?? null;
                $targetSlug = $legacyName ? ($translation[$legacyName] ?? null) : null;
                if (! $roleSlug || ! isset($targetRoleIdBySlug[$roleSlug]) || ! $targetSlug || ! isset($targetPermIdBySlug[$targetSlug])) {
                    if ($legacyName && ! $targetSlug) {
                        $unmappedPerms[$legacyName] = true;
                    }

                    continue;
                }
                // Accumulate per role+slug. Several legacy
                // grants can translate onto one slug; the
                // stored scope is the EXACT-entity grant's
                // scope when one exists (view_projects owns
                // project.view's scope) — a compound
                // sub-resource grant (view_project_discussions)
                // must not widen its parent slice's scope,
                // though it still confers the grant itself.
                $pairKey = $targetRoleIdBySlug[$roleSlug].'|'.$targetPermIdBySlug[$targetSlug];
                $noun = preg_replace('/^[^_]+_/', '', (string) $legacyName);
                $slugBase = Str::beforeLast($targetSlug, '.');
                $isExact = Str::singular((string) $noun) === Str::singular($slugBase) || $noun === $slugBase;
                $pendingGrants[$pairKey] ??= [
                    'role_id' => $targetRoleIdBySlug[$roleSlug],
                    'permission_id' => $targetPermIdBySlug[$targetSlug],
                    'exact' => null,
                    'widest' => 'none',
                ];
                if ($isExact) {
                    $pendingGrants[$pairKey]['exact'] = $pendingGrants[$pairKey]['exact'] === null
                        ? $scopeName
                        : \LaraSlice\Core\Security\Access::widerScope($pendingGrants[$pairKey]['exact'], $scopeName);
                }
                $pendingGrants[$pairKey]['widest'] = \LaraSlice\Core\Security\Access::widerScope($pendingGrants[$pairKey]['widest'], $scopeName);
            }
            foreach ($pendingGrants as $grant) {
                $scopeName = $grant['exact'] ?? $grant['widest'];
                $existing = DB::table('permission_role')
                    ->where('permission_id', $grant['permission_id'])
                    ->where('role_id', $grant['role_id'])
                    ->first();
                if (! $existing) {
                    $insert = [
                        'permission_id' => $grant['permission_id'],
                        'role_id' => $grant['role_id'],
                    ];
                    if ($targetHasScope && isset($targetTypeIdByName[$scopeName])) {
                        $insert['permission_type_id'] = $targetTypeIdByName[$scopeName];
                    }
                    DB::table('permission_role')->insert($insert);
                    $linked++;
                } elseif ($targetHasScope && isset($targetTypeIdByName[$scopeName])) {
                    DB::table('permission_role')
                        ->where('permission_id', $grant['permission_id'])
                        ->where('role_id', $grant['role_id'])
                        ->update(['permission_type_id' => $targetTypeIdByName[$scopeName]]);
                }
            }
            $unmappedList = array_keys($unmappedPerms);

            return ['status' => 'remapped', 'rows' => $linked, 'unmapped' => count($unmappedList),
                'note' => "permission_role carried (scope by type name): {$linked} grants created, {$skippedNone} explicit-none grants skipped, ".count($unmappedList).' legacy permissions unmapped'.($unmappedList ? ': '.implode(', ', array_slice($unmappedList, 0, 12)) : '').'.'];
        } catch (Throwable $e) {
            return ['status' => 'error', 'rows' => 0, 'error' => $e->getMessage()];
        }
    }

    /**
     * Post-port RBAC reconciliation. Runs after every data import. Idempotent:
     * safe to run any number of times. Repairs the exact lockout scenario where
     * a legacy import destroyed roles/permissions:
     *  1. Ensures super-admin and super-dev roles exist with correct slugs.
     *  2. Re-seeds all framework permissions via SliceManager::syncPermissions().
     *  3. Re-attaches all permissions to both privileged roles.
     */
    /**
     * Translate legacy permission names (view_employees, add_tasks)
     * onto framework permission slugs (employee_detail.view,
     * task.create) using only the SEEDED slug set as evidence.
     * A name translates when exactly one base wins the token vote
     * AND the resulting slug exists; otherwise it stays unmapped.
     *
     * @param  array<int, string>  $legacyNames
     * @param  array<int, string>  $targetSlugs
     * @param  array<string, string>  $entityBases  noun variant => root permission base
     * @return array<string, string> legacy name => slug
     */
    protected function translateLegacyPermissions(array $legacyNames, array $targetSlugs, array $entityBases = []): array
    {
        $slugSet = array_fill_keys($targetSlugs, true);
        $bases = [];
        foreach ($targetSlugs as $slug) {
            $pos = strrpos($slug, '.');
            if ($pos !== false) {
                $bases[substr($slug, 0, $pos)] = true;
            }
        }
        $bases = array_keys($bases);
        $verbActions = [
            'view' => ['view'], 'add' => ['create'], 'create' => ['create'],
            'edit' => ['edit'], 'update' => ['edit'], 'delete' => ['delete'],
            'remove' => ['delete'], 'manage' => ['manage', 'view'],
        ];
        $map = [];
        foreach ($legacyNames as $name) {
            $parts = explode('_', Str::snake($name));
            if (count($parts) < 2) {
                continue;
            }
            $verb = $parts[0];
            $actions = $verbActions[$verb] ?? [$verb];
            $noun = implode('_', array_slice($parts, 1));
            // Entity evidence first: the noun (or its number
            // variants) naming a slice lands on that slice's root.
            $entityBase = $entityBases[$noun] ?? $entityBases[Str::plural($noun)] ?? $entityBases[Str::singular($noun)] ?? null;
            if ($entityBase !== null) {
                foreach ($actions as $action) {
                    $slug = $entityBase.'.'.$action;
                    if (isset($slugSet[$slug])) {
                        $map[$name] = $slug;
                        continue 2;
                    }
                }
            }
            $nounSingular = Str::singular($noun);
            $nounTokens = explode('_', $nounSingular);
            $squashedNouns = array_unique([
                str_replace('_', '', $nounSingular),
                str_replace('_', '', $noun),
            ]);
            $best = null;
            $bestScore = 0;
            $tied = false;
            foreach ($bases as $base) {
                $baseTokens = explode('_', $base);
                $score = 0;
                if ($base === $noun || $base === $nounSingular) {
                    $score = 100;
                } elseif (array_slice($baseTokens, 0, count($nounTokens)) === $nounTokens
                    || array_slice($nounTokens, 0, count($baseTokens)) === $baseTokens) {
                    $score = 60 + 10 * count(array_intersect($baseTokens, $nounTokens));
                } elseif (($baseTokens[0] ?? null) === ($nounTokens[0] ?? null)) {
                    $score = 30;
                }
                // Squashed containment: a legacy noun that
                // spans a compound base's tokens (timelogs →
                // project_time_log) still names that entity.
                // The least compound match wins (project_time_log
                // over project_time_log_break), so the score
                // decays with the base's extra tokens.
                if ($score < 80) {
                    $squashedBase = str_replace('_', '', $base);
                    foreach ($squashedNouns as $squashedNoun) {
                        if (strlen($squashedNoun) >= 5
                            && (str_contains($squashedBase, $squashedNoun) || str_contains($squashedNoun, $squashedBase))) {
                            $score = max(65, 80 - 2 * (count($baseTokens) - count($nounTokens)));
                            break;
                        }
                    }
                }
                if ($score > $bestScore) {
                    $best = $base;
                    $bestScore = $score;
                    $tied = false;
                } elseif ($score === $bestScore && $score > 0) {
                    $tied = true;
                }
            }
            if ($best === null || $tied || $bestScore < 60) {
                continue;
            }
            foreach ($actions as $action) {
                $slug = $best.'.'.$action;
                if (isset($slugSet[$slug])) {
                    $map[$name] = $slug;
                    break;
                }
            }
        }

        return $map;
    }

    /**
     * Remap user references in imported tables from source user ids
     * to target user ids, matched by email. Runs once per import,
     * after every table (users included) has been imported, so the
     * map reflects the target's real post-merge ids. Values that do
     * not correspond to a source user are left untouched, as are
     * columns and tables outside the import list. Returns a
     * per-table, per-column count of rewritten cells.
     *
     * @param  array<int, string>  $importedTables
     * @return array<string, array<string, int>>
     */
    protected function remapUserIdentities(array $importedTables, $sourcePdo, string $driver): array
    {
        try {
            if (! Schema::hasTable('users')) {
                return [];
            }
            $sourceTables = $this->getSourceTableList($sourcePdo, $driver);
            if (! in_array('users', $sourceTables, true)) {
                return [];
            }

            $emailBySourceId = [];
            foreach ($sourcePdo->query('SELECT id, email FROM users')->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $email = strtolower(trim((string) ($row['email'] ?? '')));
                if ($email !== '') {
                    $emailBySourceId[(int) $row['id']] = $email;
                }
            }
            $targetIdByEmail = [];
            foreach (DB::table('users')->select('id', 'email')->get() as $u) {
                $targetIdByEmail[strtolower((string) $u->email)] = (int) $u->id;
            }

            $map = [];
            foreach ($emailBySourceId as $sourceId => $email) {
                $targetId = $targetIdByEmail[$email] ?? null;
                if ($targetId !== null && $targetId !== $sourceId) {
                    $map[$sourceId] = $targetId;
                }
            }
            if ($map === []) {
                return [];
            }

            $report = [];
            foreach ($importedTables as $table) {
                if ($table === 'users' || in_array($table, $this->systemAuthTables, true)) {
                    continue;
                }
                if (! Schema::hasTable($table)) {
                    continue;
                }
                $columns = array_intersect(
                    $this->userReferenceColumns,
                    Schema::getColumnListing($table)
                );
                foreach ($columns as $column) {
                    $changed = 0;
                    foreach (array_chunk($map, 200, true) as $chunk) {
                        $cases = '';
                        $ids = [];
                        foreach ($chunk as $from => $to) {
                            $cases .= ' WHEN '.(int) $from.' THEN '.(int) $to;
                            $ids[] = (int) $from;
                        }
                        $changed += DB::affectingStatement(
                            "UPDATE `{$table}` SET `{$column}` = CASE `{$column}`{$cases} ELSE `{$column}` END WHERE `{$column}` IN (".implode(', ', $ids).')'
                        );
                    }
                    if ($changed > 0) {
                        $report[$table][$column] = $changed;
                    }
                }
            }

            return $report;
        } catch (Throwable $e) {
            return ['_error' => $e->getMessage()];
        }
    }

    public function reconcileAuthAfterImport(): array
    {
        $summary = ['roles_ensured' => [], 'permissions_synced' => false, 'errors' => []];

        try {
            if (! Schema::hasTable('roles')) {
                return $summary;
            }

            $now = date('Y-m-d H:i:s');
            foreach ([
                'super-admin' => ['name' => 'Super Administrator', 'description' => 'Full unrestricted system-wide access to all slices and settings'],
                'super-dev' => ['name' => 'Platform Developer', 'description' => 'Framework developer master key: whole-system access including Slice Studio, Blueprint Studio and Porting Studio. Immune to legacy data ports.'],
            ] as $slug => $meta) {
                $exists = DB::table('roles')->where('slug', $slug)->exists();
                if (! $exists) {
                    // Repair: a legacy import may have wiped the role row entirely
                    DB::table('roles')->insert([
                        'slug' => $slug,
                        'name' => $meta['name'],
                        'description' => $meta['description'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $summary['roles_ensured'][] = $slug.' (recreated)';
                } else {
                    $summary['roles_ensured'][] = $slug.' (exists)';
                }

                // Repair: legacy rows may exist with the right name but empty slug
                // (e.g. legacy ERP role id=1 name='admin'). Never touch them — the
                // framework roles above are matched strictly by slug.
            }

            // Re-seed every framework permission and re-attach to privileged roles.
            // SliceManager::syncPermissions() is idempotent (updateOrInsert).
            try {
                $sliceManager = app(SliceManager::class);
                if (method_exists($sliceManager, 'syncPermissions')) {
                    $sliceManager->syncPermissions();
                    $summary['permissions_synced'] = true;
                }
            } catch (Throwable $e) {
                $summary['errors'][] = 'syncPermissions: '.$e->getMessage();
            }
        } catch (Throwable $e) {
            $summary['errors'][] = $e->getMessage();
        }

        return $summary;
    }
}
