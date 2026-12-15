<?php

namespace LaraSlice\Core\Tenancy\Middleware;

use Closure;
use Illuminate\Http\Request;
use LaraSlice\Core\Audit\AuditLogger;
use LaraSlice\Core\Tenancy\TenantManager;
use Symfony\Component\HttpFoundation\Response;

class IdentifyTenant
{
    /**
     * Handle an incoming request and set tenant context.
     *
     * G2 (9 Dec 2026; C7 rules 2 + 6, failure behaviour): tenant ids
     * arriving from client-influenced input — route parameters, the
     * switch_company_id input, X-Tenant-Id / X-Company-Id headers —
     * are scope CLAIMS, not facts. A claim is honoured only when the
     * authenticated caller actually belongs to the tenant
     * (TenantManager::userMayActInTenant). A member's false claim is
     * rejected (403) and audited; an anonymous caller cannot
     * establish scope from client input at all. Server-side context
     * (session, the user's own attributes) is trusted as before.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (TenantManager::isEnabled()) {
            $tenantId = null;
            $fromClientInput = false;

            // 1. Route parameter (e.g. /{tenant}/...)
            if ($request->route('company_id')) {
                $tenantId = (int) $request->route('company_id');
                $fromClientInput = true;
            } elseif ($request->route('tenant_id')) {
                $tenantId = (int) $request->route('tenant_id');
                $fromClientInput = true;
            }

            // 2. Query string override (verified below)
            if (! $tenantId && $request->filled('switch_company_id')) {
                $tenantId = (int) $request->input('switch_company_id');
                $fromClientInput = true;
            }

            // 3. Fallback to session / auth user via TenantManager —
            //    unless the value it resolved is the request's own
            //    tenant header, which is client input too.
            if (! $tenantId) {
                foreach (['X-Tenant-Id', 'X-Company-Id'] as $header) {
                    if ($request->hasHeader($header)) {
                        $tenantId = (int) $request->header($header);
                        $fromClientInput = true;
                        break;
                    }
                }
            }
            if (! $tenantId) {
                $tenantId = TenantManager::getCurrentTenantId();
            }

            if ($tenantId !== null) {
                if (! $fromClientInput) {
                    TenantManager::setTenant($tenantId);
                } elseif (TenantManager::userMayActInTenant($request->user(), $tenantId)) {
                    TenantManager::setTenant($tenantId);
                } elseif ($request->user() !== null) {
                    try {
                        AuditLogger::record([
                            'slice' => 'tenancy',
                            'action' => 'scope.context_rejected',
                            'entity_type' => 'tenant',
                            'entity_id' => $tenantId,
                            'metadata' => ['reason' => 'client-supplied tenant is not a membership of the authenticated user'],
                        ]);
                    } catch (\Throwable) {
                        // The rejection stands even if auditing fails.
                    }
                    abort(403, 'Tenant context rejected: you do not belong to the requested tenant.');
                }
                // Anonymous + client-supplied tenant: the claim is
                // ignored — no context is established, and scoped
                // queries fail closed downstream (TenantScope).
            }
        }

        return $next($request);
    }
}
