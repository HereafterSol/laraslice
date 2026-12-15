<?php

namespace LaraSlice\Core\Tenancy\Traits;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use LaraSlice\Core\Tenancy\Scopes\TenantScope;
use LaraSlice\Core\Tenancy\TenantManager;

/**
 * Tenant scoping for tenant-owned data (D4).
 *
 * Carried by the core models that hold tenant-owned operational
 * data (Settings, Workflows). The identity roots are DELIBERATELY
 * exempt — Users and its satellites, Party, Roles, and the Sanctum
 * token model are platform-global by design: a Party/Tenant is an
 * identity supplier, not an isolation boundary (Party panel
 * consensus), and authentication must resolve the principal before
 * any tenant context can exist. The exemption is declared here and
 * pinned by TenancyCoreModelsTest — it is not silent unscoped data.
 */
trait HasTenant
{
    /**
     * Boot the tenant trait for an Eloquent model.
     */
    public static function bootHasTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model) {
            // True no-op while tenancy is disabled (D4): the trait
            // is carried by every core-slice model so that enabling
            // tenancy can never silently leave core data unscoped,
            // and carrying it must change nothing while tenancy is
            // off — no attribute is read or stamped.
            if (! TenantManager::isEnabled()) {
                return;
            }
            $tenantKey = static::getTenantKeyName();
            // Only stamp when the table actually carries the key;
            // a model without the column fails closed at query
            // time (TenantScope) instead of erroring at insert.
            if (! Schema::hasColumn($model->getTable(), $tenantKey)) {
                return;
            }
            if (empty($model->{$tenantKey})) {
                $currentTenantId = TenantManager::getCurrentTenantId();
                if ($currentTenantId !== null) {
                    $model->{$tenantKey} = $currentTenantId;
                }
            }
        });
    }

    /**
     * Get the database column name used for tenant isolation.
     */
    public static function getTenantKeyName(): string
    {
        return property_exists(static::class, 'tenantKey') && ! empty(static::$tenantKey)
            ? static::$tenantKey
            : config('laraslice.tenancy.tenant_key', 'company_id');
    }
}
