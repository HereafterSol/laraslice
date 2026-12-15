<?php

namespace LaraSlice\Core\Tenancy\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Schema;
use LaraSlice\Core\Audit\AuditLogger;
use LaraSlice\Core\Tenancy\TenantManager;

class TenantScope implements Scope
{
    /**
     * Apply the tenant constraint to a given Eloquent query builder.
     *
     * C7 fail-closed (G2, 9 Dec 2026): when tenancy is enabled but no
     * scope context has been established, the query MUST NOT run
     * unscoped — a missing scope is a defect, not a default (C7 rule
     * 1, failure behaviour). The query is constrained to the empty
     * set and the missing context is recorded for audit. Explicit
     * system work opts out through TenantManager::withoutTenancy(),
     * which disables tenancy for the callback's duration.
     */
    public function apply(Builder $builder, Model $model): void
    {
        if (! TenantManager::isEnabled()) {
            return;
        }

        $keyName = method_exists($model, 'getTenantKeyName')
            ? $model->getTenantKeyName()
            : config('laraslice.tenancy.tenant_key', 'company_id');

        // D4 fail-closed: a model whose table carries no tenant
        // key column cannot be scoped — the query returns the
        // empty set (never unscoped rows, never a SQL error) and
        // the gap is audited, so enabling tenancy on an install
        // whose core models lack the column is loud, not silent.
        if (! Schema::hasColumn($model->getTable(), $keyName)) {
            $builder->whereRaw('0 = 1');
            $this->auditMissingColumn($model, $keyName);

            return;
        }

        $tenantId = TenantManager::getCurrentTenantId();
        if ($tenantId === null) {
            $builder->whereRaw('0 = 1');
            $this->auditMissingContext($model);

            return;
        }

        $builder->where($model->getTable().'.'.$keyName, $tenantId);
    }

    /**
     * Record the missing scope context (C7 failure behaviour). Never
     * allowed to break the query it annotates.
     */
    /**
     * Record the unscoped-model gap (D4 failure behaviour). Never
     * allowed to break the query it annotates.
     */
    private function auditMissingColumn(Model $model, string $keyName): void
    {
        try {
            AuditLogger::record([
                'slice' => 'tenancy',
                'action' => 'scope.missing_column',
                'entity_type' => $model->getTable(),
                'metadata' => ['reason' => "tenancy enabled but table has no {$keyName} column; query failed closed"],
            ]);
        } catch (\Throwable) {
            // Auditing annotates the failure; it must never mask it.
        }
    }

    private function auditMissingContext(Model $model): void
    {
        try {
            AuditLogger::record([
                'slice' => 'tenancy',
                'action' => 'scope.missing_context',
                'entity_type' => $model->getTable(),
                'metadata' => ['reason' => 'tenancy enabled, no tenant context resolved; query failed closed'],
            ]);
        } catch (\Throwable) {
            // Auditing annotates the failure; it must never mask it.
        }
    }
}
