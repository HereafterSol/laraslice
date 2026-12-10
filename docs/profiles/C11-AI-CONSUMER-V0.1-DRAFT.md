# C11 / P-AI-CONSUMER Profile Specification (v0.1 DRAFT)

> **Status: DRAFT (0.1.0-draft).** Not graduated. Covers the machine-consumer contract across all LaraSlice surfaces (CLI, MCP, HTTP Metadata/Explorer, Copilot) so external and embedded AI agents operate against one deterministic specification.

## 1. Scope & Non-Claims

This profile standardizes how an AI agent discovers, plans, confirms, and executes operations over a LaraSlice runtime without scraping prose or guessing hidden endpoints.

- Every normative size threshold in this profile is measured in **UTF-8 bytes** (`strlen()`), never in approximate tokenizer counts. Informative token figures (~4 bytes/token) are non-normative orientation only.
- Graduation requires multi-runtime parity across two independent runtimes executing the `agent-surface.json` contract. Today only the Laravel runtime implements this draft.

---

## 2. Operation Catalog

Every operation exposed to an agent declares a catalog entry inside `agent-surface.json`:

| Field | Type | Rules |
|---|---|---|
| `id` | string | Stable surface operation identifier (e.g. `slice.index`, `plan.apply`, `slice.code_map`) |
| `capability` | string | Canonical parity capability key (e.g. `metadata.index`, `metadata.code_map`, `confirm.apply`) |
| `kind` | enum | `read` \| `plan` \| `apply` \| `destructive` |
| `confirmation` | enum | `none` \| `proposal` \| `two_step_plan_hash` |
| `idempotent` | boolean | Whether re-invocation with identical inputs produces the same result safely |
| `permission` | string\|null | Required permission/ability gate before execution |
| `entrypoint` | string | Concrete CLI command, MCP tool name, or HTTP `METHOD /path` |

### Core Canonical Capabilities

| Capability | Kind | Confirmation | Required Surfaces |
|---|---|---|---|
| `metadata.index` | `read` | `none` | `cli`, `mcp`, `http`, `copilot` |
| `metadata.describe` | `read` | `none` | `cli`, `mcp`, `http`, `copilot` |
| `metadata.schema` | `read` | `none` | `cli`, `mcp`, `http`, `copilot` |
| `metadata.code_map` | `read` | `none` | `cli`, `mcp`, `http`, `copilot` |
| `context.budgets` | `read` | `none` | `cli`, `mcp`, `http` |
| `validation.check` | `read` | `none` | `cli`, `mcp`, `http` |
| `plan.diff` | `plan` | `none` | `cli`, `http` |
| `confirm.propose` | `plan` | `proposal` | `mcp`, `http` |
| `confirm.execute` | `apply` | `two_step_plan_hash` | `mcp`, `http` |
| `chat.complete` | `read` | `none` | `cli`, `http`, `copilot` |

---

## 3. Canonical Error Registry

All machine surfaces MUST emit structured error envelopes carrying a registered `error.code`:

```json
{
  "success": false,
  "error": {
    "code": "E_CONFIRMATION_REQUIRED",
    "message": "Human-readable explanation",
    "retryable": false,
    "details": {}
  }
}
```

| Code | HTTP Status | Category | Retryable | Meaning |
|---|---|---|---|---|
| `E_SLICE_NOT_FOUND` | 404 | `not_found` | `false` | Slice handle/path does not match any discovered slice |
| `E_AMBIGUOUS_SLICE` | 422 | `conflict` | `false` | Duplicate slice name requires exact `path` disambiguation |
| `E_CORE_SLICE_LOCKED` | 403 | `auth` | `false` | Core package slice is immutable in Studio/agent mutations |
| `E_CONFIRMATION_REQUIRED` | 409 | `state` | `false` | Write operation requires an explicit confirmed proposal token |
| `E_CONFIRMATION_EXPIRED` | 410 | `state` | `true` | Confirmation TTL elapsed; re-plan required |
| `E_CONFIRMATION_MISMATCH` | 409 | `conflict` | `false` | Supplied arguments/plan hash differ from the confirmed proposal |
| `E_VALIDATION_FAILED` | 422 | `validation` | `false` | Input parameters failed schema or manifest validation |
| `E_PERMISSION_DENIED` | 403 | `auth` | `false` | Caller lacks required RBAC role/permission scope |
| `E_TENANT_REQUIRED` | 403 | `auth` | `false` | Multi-tenant context is unbound (fail-closed) |
| `E_POLICY_IMMUTABLE` | 403 | `auth` | `false` | Protected policy-as-code rule cannot be weakened at runtime |
| `E_STALE_MANIFEST` | 409 | `conflict` | `true` | Optimistic manifest digest mismatch; reload before retrying |
| `E_BUDGET_EXCEEDED` | 413 | `budget` | `false` | Payload exceeds rung UTF-8 byte budget; narrow scope or paginate |
| `E_PROVIDER_UNAVAILABLE` | 503 | `provider` | `true` | Configured CLI seat or HTTP provider unavailable/misconfigured |
| `E_RATE_LIMITED` | 429 | `provider` | `true` | Per-actor or per-route rate limit exceeded |

---

## 4. Plan / Apply State Machine

Every agentic write/mutation follows one closed lifecycle:

```
  draft ──[plan]──> planned ──[propose]──> pending_confirmation
     │                                        │        │
     │                              [reject]  ▼        ▼ [ttl_elapsed]
     │                                    rejected   expired
     │                                        ▲
     └────────────────────[confirm(plan_hash)]┘
                                 │
                                 ▼
                             confirmed ──[execute]──> applying ──> applied
                                                         │
                                                         └──> failed
```

Invariants:
1. `apply` MUST NOT run from `draft`, `planned`, `rejected`, or `expired`.
2. Transition `pending_confirmation -> confirmed -> applying` requires exact equality between the supplied `plan_hash` and the canonical digest recorded at proposal creation.
3. Terminal states (`applied`, `failed`, `expired`, `rejected`) NEVER re-enter `confirmed`; create a new `planned` proposal instead.
4. Destructive operations additionally require explicit destructive acknowledgement in the proposal payload.

---

## 5. Canonicalisation Rules for Plan Hashes

To prevent hash drift between languages, runtimes, or JSON encoders, a plan payload is canonicalised BEFORE hashing:

1. **Encoding:** UTF-8 with LF (`\n`) line endings if any multiline string exists; Unicode strings normalized (NFC when `ext-intl` `Normalizer` is available).
2. **Map Key Sorting:** All associative arrays / JSON objects have keys converted to UTF-8 strings and sorted lexicographically by binary byte order (`ksort($map, SORT_STRING)`), applied recursively at every nesting depth.
3. **List Preservation:** Sequential arrays (0..N-1 lists) preserve exact element order; nested maps inside lists are recursively canonicalised.
4. **Numeric Normalisation:** Integers emit without decimals; floats are formatted canonically without trailing fractional zeros (`-0.0` normalizes to `0`). Booleans are lowercase `true`/`false`; null is `null`.
5. **Serialization:** Compact JSON with `JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE` (no insignificant whitespace). Empty associative objects vs empty lists: metadata objects empty at root normalize identically inside a typed wrapper.
6. **Digest:** `plan_hash = "sha256:" . hash('sha256', canonical_json)`.

---

## 6. `agent-surface.json` Manifest Specification

Each surface target ships a generated `agent-surface.json` validated against `schemas/c11-ai-consumer-v0.1.json`:
- CLI target (`conformance/surfaces/cli.agent-surface.json`)
- MCP target (`conformance/surfaces/mcp.agent-surface.json`)
- HTTP Metadata/Explorer target (`conformance/surfaces/http.agent-surface.json`)
- Copilot target (`conformance/surfaces/copilot.agent-surface.json`)

The **capability-parity matrix** MUST be generated directly from these manifests (never hand-maintained). CI fails if the committed matrix diverges from a fresh generation over all surface manifests.

---

## 7. CLI-Seat-as-Provider Pattern (Copilot + HTTP Fallback)

Under one unified config block (`config('laraslice.ai')`), local developer CLI seats are first-class Copilot providers alongside remote HTTP APIs:

- **Supported CLI seats:** `claude` (Anthropic Claude Code CLI), `codex` (OpenAI Codex CLI), `agy` (Antigravity CLI).
- **Zero static token duplication:** Each seat executes locally via a strict non-interactive argument template (`proc_open`, disabled stdin by default, wall-clock timeout, no shell interpolation).
- **Graceful HTTP-API Fallback:** If `laraslice.ai.cli_fallback_provider` (e.g. `openai`, `anthropic`, `ollama`) is configured and the selected CLI seat binary is unavailable, disabled in the current environment, or returns a process/seat failure, `ProviderClient` transparently falls back to the configured HTTP API provider and surfaces the resolved execution backend (`seat` vs `http_fallback`) in metadata headers/logs.
- **Safety boundary:** CLI seats run only with explicit opt-in configuration, never expose raw arbitrary shell execution to unauthenticated callers, and preserve standard Copilot read-only/confirmation boundaries.
