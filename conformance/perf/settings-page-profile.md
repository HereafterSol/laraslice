# Defect — authenticated pages are slow; settings page is the worst case

**Profiled:** 9 Dec 2026, INSANIFI lab install (SQLite) + testbench.
**Reported by:** original audit (settings page 3.8–5.6 s local, ERP
install on MariaDB). Treated as an unprofiled defect per the programme
ruling — root cause below, not a "budget violation" shrug.

## Measurements (lab)

| Route | TTFB (browser) | Kernel total | Queries | Query time |
|---|---|---|---|---|
| /admin/settings | 2.7 s | 2.49 s | 48 | 1.43 s |
| /media | 1.7 s | 1.54 s | 41 | 1.18 s |
| /dashboard | 2.5 s | 1.31 s | 38 | 1.07 s |

Transfer is small (160–240 KB, 4 resources) — this is server time.

## Root cause (three compounding factors)

1. **Audit writes on the READ path.** `security / access.platform_grant`
   is 622 of 640 rows in the lab audit table: permission checks that
   resolve a platform grant write an audit record. A single page GET
   performs ~10–11 audit inserts (navigation + page checks).
2. **Hash-chain append per write.** Every `AuditLogger::record()` with
   a local origin runs `AuditChain::lastLocalHash()` (a SELECT over
   `laraslice_audit_logs`) plus the INSERT. Cost per page grows with
   audit-table size — on the MariaDB install with a large audit table
   this is the 3.8–5.6 s settings page (settings triggers the most
   checks). Query time is 75–85 % of total request time.
3. **Repeated schema probes.** 5× `Schema::hasTable('settings')` per
   request — a settings-path probe that bypasses the schema cache.

## Recommended fix (for the owning programme, not applied here)

- Audit grant **changes**, not grant **checks**; if check-auditing is
  required, sample or batch it — never one chained write per check.
- Keep the chain head in a per-request static (and, at scale, a
  dedicated chain-state row) instead of a SELECT per append.
- Route the settings probe through SchemaCache.

## Budgets status

Query-count + server budgets exist in WARN mode
(`conformance/perf/budgets.json`, `tests/Feature/PerfBudgetTest.php`;
first run recorded in `last-run.json`: settings hub 13 queries /
1472 ms testbench — time breach warned, media + login clean).
Transfer: production-mode lab pages measure 160–242 KB — inside the
300 KB standard budget. CWV: deferred (no hosting).
