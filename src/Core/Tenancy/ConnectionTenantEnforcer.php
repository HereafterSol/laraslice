<?php

declare(strict_types=1);

namespace LaraSlice\Core\Tenancy;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use LaraSlice\Core\Discovery\SliceManager;

/**
 * Connection-Level Tenant Context & Fail-Closed Evaluator (Adopt item).
 *
 * Sets / resets DB session variables on drivers supporting engine-level
 * Row-Level Security (PostgreSQL `app.tenant_id`, MySQL `@laraslice_tenant_id`),
 * and provides an explicit fail-closed query guard + PostgreSQL RLS policy DDL
 * generator. Drivers without native RLS (SQLite, standard MySQL queries) remain
 * explicitly documented as falling back to Eloquent TenantScope + query guard.
 */
final class ConnectionTenantEnforcer
{
    /** Evaluate driver capabilities for native connection-level tenant isolation. */
    public static function evaluateDriver(string $driver): array
    {
        return match (strtolower($driver)) {
            'pgsql' => [
                'driver' => 'pgsql',
                'native_rls_supported' => true,
                'session_variable' => 'app.tenant_id',
                'fail_closed_capability' => 'full_engine_rls',
                'notes' => 'PostgreSQL enforces CREATE POLICY USING (tenant_col = current_setting(\'app.tenant_id\', true)::bigint) fail-closed across raw queries too.',
            ],
            'mysql', 'mariadb' => [
                'driver' => strtolower($driver),
                'native_rls_supported' => false,
                'session_variable' => '@laraslice_tenant_id',
                'fail_closed_capability' => 'session_var_and_eloquent_scope',
                'notes' => 'MySQL sets session variable for triggers/views; raw ad-hoc queries still require TenantScope or view wrappers.',
            ],
            default => [
                'driver' => strtolower($driver),
                'native_rls_supported' => false,
                'session_variable' => null,
                'fail_closed_capability' => 'eloquent_scope_and_query_guard',
                'notes' => 'Driver lacks native session variables / RLS; relies on TenantScope plus strict query guard when armed.',
            ],
        };
    }

    /** Bind or clear the tenant session variable on the database connection (fail-closed). */
    public static function bindConnection(ConnectionInterface $connection, int|string|null $tenantId): void
    {
        $driver = strtolower($connection->getDriverName());

        if ($driver === 'pgsql') {
            if ($tenantId === null || $tenantId === '') {
                $connection->statement('RESET app.tenant_id');
            } else {
                $connection->statement("SELECT set_config('app.tenant_id', ?, false)", [(string) $tenantId]);
            }

            return;
        }

        if ($driver === 'mysql' || $driver === 'mariadb') {
            if ($tenantId === null || $tenantId === '') {
                $connection->statement('SET @laraslice_tenant_id = NULL');
            } else {
                $connection->statement('SET @laraslice_tenant_id = ?', [(string) $tenantId]);
            }
        }
    }

    /** Generate fail-closed PostgreSQL RLS SQL statements for a multitenant table. */
    public static function postgresRlsStatements(string $table, string $tenantColumn = 'tenant_id'): array
    {
        $cleanTable = preg_replace('/[^a-zA-Z0-9_]/', '', $table) ?: 'records';
        $cleanCol = preg_replace('/[^a-zA-Z0-9_]/', '', $tenantColumn) ?: 'tenant_id';
        $policy = "laraslice_{$cleanTable}_tenant_isolation";

        return [
            "ALTER TABLE {$cleanTable} ENABLE ROW LEVEL SECURITY;",
            "ALTER TABLE {$cleanTable} FORCE ROW LEVEL SECURITY;",
            "DROP POLICY IF EXISTS {$policy} ON {$cleanTable};",
            "CREATE POLICY {$policy} ON {$cleanTable} USING (NULLIF(current_setting('app.tenant_id', true), '') IS NOT NULL AND {$cleanCol}::text = current_setting('app.tenant_id', true)) WITH CHECK (NULLIF(current_setting('app.tenant_id', true), '') IS NOT NULL AND {$cleanCol}::text = current_setting('app.tenant_id', true));",
        ];
    }

    /**
     * Collect tables marked `multitenant: true` from discovered SliceContracts.
     *
     * @return list<array{slice: string, table: string, tenant_key: string}>
     */
    public static function multitenantTables(?SliceManager $manager = null): array
    {
        $manager ??= app(SliceManager::class);
        $tables = [];

        foreach ($manager->getActiveSlices() as $slice) {
            if (! ($slice->raw['multitenant'] ?? false)) {
                continue;
            }
            $key = (string) ($slice->raw['tenant_key'] ?? config('laraslice.tenancy.column', 'tenant_id'));
            $primaryTable = $slice->primaryTable();
            if ($primaryTable) {
                $tables[] = ['slice' => $slice->name, 'table' => $primaryTable, 'tenant_key' => $key];
            }
        }

        return $tables;
    }

    /**
     * Validate whether a raw SQL statement referencing a strict multitenant table has bound tenant context.
     * Throws on unbound access when armed in fail-closed mode.
     */
    public static function guardRawSql(string $sql, array $multitenantTables, int|string|null $currentTenantId, bool $bypassActive = false): void
    {
        if ($bypassActive || ($currentTenantId !== null && $currentTenantId !== '')) {
            return;
        }

        $lower = strtolower($sql);
        if (str_contains($lower, 'sqlite_master') || str_contains($lower, 'information_schema') || str_starts_with(trim($lower), 'create ') || str_starts_with(trim($lower), 'alter ') || str_starts_with(trim($lower), 'drop ')) {
            return;
        }

        foreach ($multitenantTables as $entry) {
            $tbl = preg_quote(strtolower((string) $entry['table']), '/');
            if (preg_match('/\b(?:from|into|update|join)\s+[`"\[]?'.$tbl.'[`"\]]?\b/', $lower)) {
                throw new \RuntimeException(
                    "Fail-closed tenancy block [E_TENANT_REQUIRED]: query touched multitenant table '{$entry['table']}' without an active tenant context."
                );
            }
        }
    }
}
