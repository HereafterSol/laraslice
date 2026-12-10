# Marketplace Gating Checklist & Policy (D18 — Closed)

> **Status: CLOSED (Decision D18).** LaraSlice does NOT ship, enable, or open a remote slice marketplace or unvetted remote package registry. This document and the corresponding `LaraSlice\Core\Governance\MarketplaceGate` evaluator define the **pre-opening gate checklist** that MUST pass before any third-party distribution channel could ever be opened.

## Hard Invariants (D18)

1. No remote marketplace UI, catalog browse route, or automatic remote download/install endpoint is exposed in Studio, CLI, or MCP.
2. Any candidate slice archive evaluated for local offline/staging validation MUST pass every gate below fail-closed (`allowed: false` on any failure).

---

## Mandatory Gate Checklist

### Gate 1: Cryptographic Signing & Identity
- Bundle carries a valid detached signature / provenance envelope conforming to `schemas/security-provenance-v0.1.json`.
- Signing `key_id` is non-empty and matches an explicitly trusted signer record.
- Bundle payload SHA-256 content digest matches every included file hash.

### Gate 2: Revocation List Check
- Signer `key_id` and slice `name@version` MUST NOT appear on the configured revocation list (`conformance/governance/revoked.json` or configured store).
- Revoked packages/keys fail immediately with `gate.revoked`, overriding any locally cached approval.

### Gate 3: Capability Manifest & Boundary Declaration
Every third-party package must explicitly declare sensitive capabilities inside `capabilities` of its bundle manifest:
- `network`: outbound HTTP/webhook hosts or disabled (`false`)
- `raw_sql`: whether `DB::statement` / `DB::raw` / custom SQL is used (`bool` + justification)
- `migrations`: schema tables created/altered
- `file_writes`: filesystem paths or storage disks written outside slice sandbox

Any undeclared sensitive capability detected in Gate 4 fails the gate (`gate.undeclared_capability`).

### Gate 4: Static Analysis & Dangerous API Scan
Automated AST/pattern scan across all PHP/Blade files inside the candidate slice:
- Blocks dangerous runtime calls (`eval`, `exec`, `shell_exec`, `system`, `passthru`, `proc_open`, `unserialize` without allowed_classes) unless explicitly whitelisted and disallowed for untrusted bundles.
- Flags raw SQL calls (`DB::raw`, `DB::statement`, `DB::select`, `whereRaw`), network HTTP calls (`Http::`, `curl_`, `GuzzleHttp`), DB migrations (`Schema::create`, `Schema::table`), and filesystem writes (`file_put_contents`, `Storage::disk(...)`) and verifies each detected usage is declared in Gate 3's capability manifest.
- Verifies C1/Slice boundary isolation (no cross-slice private model imports, no unguarded `public` routes missing auth/permission middleware).

### Gate 5: Sandboxed Install Preview (Dry-Run)
Before any filesystem or database mutation occurs:
- Computes deterministic file collision plan, route prefix collision check against installed slices, and migration table/column diff inside an isolated temporary/staging directory (`dry_run: true`).
- Aborts if any core slice file (`src/Slices/`) or existing route name would be shadowed or overwritten.
