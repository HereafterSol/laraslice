# Connection-Level Tenant Enforcement Evaluation

This note evaluates fail-closed connection-level tenant enforcement across LaraSlice's supported database drivers (`pgsql`, `mysql`/`mariadb`, `sqlite`) and documents implemented controls vs engine gaps.

## Evaluation Summary

| Driver | Session Context Binding | Engine-Level Fail-Closed RLS | Status in LaraSlice |
|---|---|---|---|
| **PostgreSQL (`pgsql`)** | `SELECT set_config('app.tenant_id', ?, false)` / `RESET app.tenant_id` | **Yes** (`ENABLE ROW LEVEL SECURITY` + `FORCE ROW LEVEL SECURITY`) | **Supported:** `ConnectionTenantEnforcer::bindConnection()` binds/resets `app.tenant_id` and `postgresRlsStatements()` generates fail-closed policies returning zero rows when `app.tenant_id` is unset/empty. |
| **MySQL / MariaDB** | `SET @laraslice_tenant_id = ?` / `NULL` | **Gap** (no native table-level RLS in standard SQL tables) | **Partial + Query Guard:** Session variable bound per connection; raw queries still rely on Eloquent `TenantScope` and `ConnectionTenantEnforcer::guardRawSql()` unless fronted by views. |
| **SQLite (`sqlite` / `:memory:`)** | No session variables | **Gap** (dev/test engine lacks RLS and session GUCs) | **App/Query Guard:** `TenantScope` enforces fail-closed on models (`whereRaw('1 = 0')`), and `ConnectionTenantEnforcer::guardRawSql()` blocks raw SQL touching declared `multitenant` tables when armed without tenant context. |

## Fail-Closed Invariant

Regardless of driver, multi-tenant code in LaraSlice defaults to fail-closed:
1. Unauthenticated / unresolved HTTP requests do NOT fall back to a default tenant (`IdentifyTenant` clears tenant state between requests).
2. Models using `HasTenant` append `WHERE 1 = 0` in strict mode when no tenant is bound.
3. On PostgreSQL deployments requiring raw-query enforcement (BI queries, custom SQL reports), apply `ConnectionTenantEnforcer::postgresRlsStatements()` across every table listed by `ConnectionTenantEnforcer::multitenantTables()` and bind `app.tenant_id` via `ConnectionTenantEnforcer::bindConnection()`.
