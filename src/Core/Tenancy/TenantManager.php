<?php

namespace LaraSlice\Core\Tenancy;

use Closure;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Session;

class TenantManager
{
    protected static ?int $overrideTenantId = null;

    protected static bool $bypass = false;

    /**
     * Determine if multi-tenancy is active.
     */
    public static function isEnabled(): bool
    {
        if (static::$bypass) {
            return false;
        }

        return (bool) Config::get('laraslice.tenancy.enabled', false);
    }

    /**
     * Enable tenancy mode at runtime.
     */
    public static function enable(): void
    {
        Config::set('laraslice.tenancy.enabled', true);
        static::$bypass = false;
    }

    /**
     * Disable tenancy mode at runtime.
     */
    public static function disable(): void
    {
        Config::set('laraslice.tenancy.enabled', false);
    }

    /**
     * Resolve the active Tenant ID from runtime, session, auth user, or request headers.
     */
    public static function getCurrentTenantId(): ?int
    {
        if (static::$bypass) {
            return null;
        }

        if (static::$overrideTenantId !== null) {
            return static::$overrideTenantId;
        }

        $tenantKey = Config::get('laraslice.tenancy.tenant_key', 'company_id');

        $user = auth()->user();

        // 1. Session active company / tenant — a claim, honoured only
        // for a caller who actually belongs to that tenant. An
        // anonymous session/header can never establish scope.
        foreach (['active_tenant_id', 'active_company_id'] as $sessionKey) {
            if (Session::has($sessionKey)) {
                $claimed = (int) Session::get($sessionKey);
                if ($user && static::userMayActInTenant($user, $claimed)) {
                    return $claimed;
                }
                break;
            }
        }

        // 2. Authenticated user attribute
        if ($user) {
            if (isset($user->{$tenantKey}) && $user->{$tenantKey} !== null) {
                return (int) $user->{$tenantKey};
            }
            if (isset($user->company_id) && $user->company_id !== null) {
                return (int) $user->company_id;
            }
            if (isset($user->tenant_id) && $user->tenant_id !== null) {
                return (int) $user->tenant_id;
            }
        }

        // 3. Request Header (API / Webhooks) — same membership rule.
        foreach (['X-Tenant-Id', 'X-Company-Id'] as $header) {
            if (request()->hasHeader($header)) {
                $claimed = (int) request()->header($header);
                if ($user && static::userMayActInTenant($user, $claimed)) {
                    return $claimed;
                }
                break;
            }
        }

        return null;
    }

    /**
     * Membership check for client-supplied scope (G2, 9 Dec 2026;
     * C7 rule 2 + rule 6): a caller may establish tenant context for
     * a tenant only when they actually belong to it. Belonging means:
     *  - the caller is super-admin (or super-dev under scope 'all' —
     *    the declared platform-admin exception), or
     *  - the caller's own tenant attribute (the configured tenant
     *    key, then company_id / tenant_id) equals the tenant, or
     *  - the caller has a `companies` or `tenants` relation (host
     *    apps with pivot membership) containing the tenant.
     * Anything else — including an anonymous caller — may not act in
     * the tenant.
     */
    public static function userMayActInTenant(mixed $user, int $tenantId): bool
    {
        if (! is_object($user)) {
            return false;
        }

        try {
            if (\LaraSlice\Core\Security\Access::isSuperAdmin($user)
                || (\LaraSlice\Core\Security\Access::isSuperDev($user)
                    && \LaraSlice\Core\Security\Access::superDevScope() === 'all')) {
                return true;
            }
        } catch (\Throwable) {
            // Fall through to attribute / relation membership.
        }

        $tenantKey = Config::get('laraslice.tenancy.tenant_key', 'company_id');
        foreach (array_unique([$tenantKey, 'company_id', 'tenant_id']) as $attr) {
            if (isset($user->{$attr}) && (int) $user->{$attr} === $tenantId) {
                return true;
            }
        }

        foreach (['companies', 'tenants'] as $relation) {
            if (! method_exists($user, $relation)) {
                continue;
            }
            try {
                $items = $user->{$relation};
                if ($items === null && method_exists($user, $relation)) {
                    $items = $user->{$relation}();
                    $items = method_exists($items, 'get') ? $items->get() : null;
                }
                foreach ($items ?? [] as $item) {
                    if (! is_object($item)) {
                        continue;
                    }
                    $candidates = [];
                    if (method_exists($item, 'getKey')) {
                        $candidates[] = $item->getKey();
                    }
                    foreach (['id', 'company_id', 'tenant_id'] as $attr) {
                        if (isset($item->{$attr})) {
                            $candidates[] = $item->{$attr};
                        }
                    }
                    if (in_array($tenantId, array_map('intval', $candidates), true)) {
                        return true;
                    }
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return false;
    }

    /**
     * Set the current tenant context.
     */
    public static function setTenant(?int $tenantId): void
    {
        static::$overrideTenantId = $tenantId;
        if ($tenantId !== null) {
            Session::put('active_tenant_id', $tenantId);
            Session::put('active_company_id', $tenantId);
        } else {
            Session::forget('active_tenant_id');
            Session::forget('active_company_id');
        }
    }

    /**
     * Execute a callback without any tenant scoping (e.g. system jobs, platform admin).
     */
    public static function withoutTenancy(Closure $callback): mixed
    {
        $previousBypass = static::$bypass;
        static::$bypass = true;

        try {
            return $callback();
        } finally {
            static::$bypass = $previousBypass;
        }
    }
}
