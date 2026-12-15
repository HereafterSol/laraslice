<!-- On-demand reference for the laraslice skill. Moved verbatim from SKILL.md core on 11 Dec 2026 (context-budget split: core <= 49,152 B). Canonical home: skills/laraslice/references/mcp-copilot.md -- edit here, not in a mirror. -->

## 11. Model Context Protocol (MCP) Server & AI Copilot Architecture

LaraSlice features a native **Model Context Protocol (MCP)** server and an integrated **Context-Aware AI Copilot**.

### 1. Connecting AI Agents via MCP (`laraslice:mcp`)
IDEs such as Cursor, Antigravity, and Claude Code connect directly to LaraSlice via JSON-RPC 2.0 stdio:
```json
{
  "mcpServers": {
    "laraslice": {
      "command": "php",
      "args": ["artisan", "laraslice:mcp"]
    }
  }
}
```

### 2. Available MCP Tools in LaraSlice
| Tool Name | Parameters | Description |
| :--- | :--- | :--- |
| `list_slices` | `domain?` | List all discovered slices, domain groups, status, version, and models. |
| `toggle_slice` | `slice?`, `domain?`, `action` | Enable or disable an individual slice or entire domain group. |
| `seed_slice` | `slice?`, `domain?`, `count?` | Seed realistic relational dummy data for a slice or domain. |
| `wipe_slice_data` | `slice?`, `domain?`, `force?` | Truncate records for a slice or domain while keeping code intact. |
| `destroy_slice` | `slice?`, `domain?`, `mode`, `force?` | Complete teardown: drop tables, clean migrations, delete files. |
| `get_slice_schema` | `slice` | Inspect declarative schema, columns, child tables, and relationships. |
| `scaffold_slice` | `name`, `domain?`, `fields?`, `workflow?`, `flutter?` | Generate an end-to-end vertical slice with models, views, and routes. |
| `query_database_metrics` | *(none)* | Live telemetry: total users, active users, roles, audit counts, table list. |
| `prune_audit_logs` | `days?`, `slice?` | Prune security and audit log entries older than retention period. |
| `get_page_context` | `path` | Deep inspection of any screen/route (models used, permissions, controls). |
| `search_slices` | `query` | Ranked search over the slice index (read-only). |
| `get_slice_history` | `slice` | Declaration history entries for one slice (read-only). |
| `get_slice_diff` | `slice`, `entry?` | Unified diff of a history entry (read-only). |

Write tools (`toggle_slice`, `seed_slice`, `scaffold_slice`,
`wipe_slice_data`, `destroy_slice`, `prune_audit_logs`) are two-phase:
the proposer NEVER receives the confirmation token and can never approve
its own proposal — approval is out of band by a different principal
(proposer ≠ approver, agents never approve). A freeze switch blocks
agent writes entirely.

### 3. OpenCode Free Model & Floating AI Copilot Bubble
- **Zero API Key Requirement**: Default provider is **OpenCode Free** (powered by open weights models like Llama 3.3 70B & Qwen 2.5 Coder + LaraSlice Native Cognitive Engine). Works out of the box with zero paid API keys.
- **Floating Copilot Bubble (`<x-ui.ai-copilot-bubble />`)**:
  - Displays as a non-intrusive floating bubble on any screen.
  - Automatically detects the current page route and URL hash (e.g. `/admin/users/settings#mfa`).
  - Answers live operational questions with real database facts (*"How many users do we have?"*, *"Explain this page"*, *"What is our audit retention?"*).
  - Fully aware of Slice Studio actions: toggling slices, wiping slice data, wiping domain data, and adding fields.
- **Custom Provider Extensibility**:
  - Supports OpenAI, Google Gemini, Anthropic Claude, OpenRouter, and local Ollama via the UI switcher or `settings` table keys (`ai.openai_api_key`, `ai.gemini_api_key`, etc.).
  - **Local AI CLI seats**: an already-authenticated local AI command-line subscription can serve as the provider (`ai.default_provider` = seat id; Settings → AI lists seats and the test endpoint runs a real call). The engine spawns the seat argv-only in a temp cwd with a read-only/plan sandbox and a pinned environment; no API key is stored by the framework. Seat answers can be slow (tens of seconds) — that is a property of the seat, surfaced honestly in the UI.
- **Honest routing + source labels**: with a provider connected, built-in handlers intercept only questions they can answer COMPLETELY (exact counts, slice fact sheets incl. required-ness, plain not-found for a named slice that does not exist). Design/advice, page-explanation, multi-part and ops-specific questions go to the provider whole — never a partial count-only reply. Pure counts stay instant built-in answers. Every bubble reply carries a visible source badge ("Provider · <name>" vs "Built-in · live facts"); responses carry `source: built-in|provider`. Write requests from the bubble are proposal-only (insert/form card) — never a silent write.


### 4. LaraSlice Copilot Slash (`/`) Commands & MySQL Column Introspection (v1.2.0)
The in-browser AI Copilot provides live conversational commands tailored to the active screen:
- `/fields [table]`: Live introspects column schema (`Field`, `Type`, `Nullable`, `Key`, `Default`) via native MySQL queries.
- `/add-field [table] [field]`: Previews inferred column types and opens 1-click migration execution.
- `/relations`: Displays the aggregate parent-child entity tree and foreign keys (e.g. `user_id -> users.id`).
- `/permissions`: Inspects declared slice capabilities (`users.view`, `users.create`, `users.mfa`, etc.).
- `/nav`: Displays live sidebar navigation configuration, group order, and routes.
- `/logs`: Displays migration version trail and security audit retention statistics.
- `/suggest-fields [table]`: Catalog of enterprise fields tailored to the table context.
- `/seed [slice]`: Seeds realistic, relationally-consistent demo data in 1-click.
- `/wipe [slice]`: Safely wipes and truncates slice-specific data with cascade protections.

### 5. Conversational Field Migrations & Schema Evolution
When a user asks: `"add [field] in [table]"`, the AI Copilot:
1. Evaluates table compatibility and column presence.
2. Infers appropriate SQL type (`string`, `text`, `integer`, `decimal`, `boolean`, `date`, `timestamp`, `json`).
3. Enforces `nullable: true` by default to prevent breaking existing production rows.
4. Renders an interactive card in the chat window with enterprise recommendations chips and a single-click button: **`⚡ Apply Migration & Add Field Now`** which executes `POST /laraslice/wizard/add-field` directly.

### 6. The discovery ladder, the Explorer, and confirmed writes (the AI surface contract)
AI consumers never ingest a whole system. One ladder serves MCP, the Copilot, and HTTP alike, projected at runtime from the Hearts (never from generated files):
- **Index** — one compact row per slice (`GET /laraslice/studio/metadata`, MCP `list_slices`).
- **Describe** — one slice's full projection: fields, relations, operations, auth (`GET /laraslice/studio/metadata/{slice}`; `?ui=1` adds the UI tier on request only). A versioned schema contract (`laraslice/slice-schema` v1) plus the **Explorer** (`/laraslice/studio/explorer/{slice}`) turn a describe into invocable forms for the operations the schema can derive; everything else is inspect-only, with the reason stated.
- **Call** — payload budgets are per capability tier (`ai.ladder`: frontier / free / webgpu / on_device context budgets; unknown tier falls back to `free`). Validation failures return per-issue, self-repair-shaped errors (`{field, problem, expected}`) — fix the named field and resubmit.
- **Writes are two-phase, always.** No AI-initiated write executes in one step. A write tool called without a token returns a proposal (`status: requires_confirmation`) with a validated approval spec (a typed component catalog: operation · field · warning · note · expiry) and a signed token (`ai.confirmation.ttl_seconds`, default 300): HMAC-bound to the exact tool/operation, the exact arguments, the proposing user, and the surface. Execution verifies signature → binding → user → expiry → argument hash, then consumes the token (single-use; a failed verification does NOT consume it). Tokens from the user-less stdio channel are channel-bound, not person-bound. Direct human-session HTTP is ordinary UI use and is not gated by this protocol.
- **Strict binding + declared update semantics.** Slice write paths bind strictly: type-invalid input is rejected with a 422 carrying per-issue errors — never silently coerced (a blank string on a blank-allowed field is the one exemption). Update behaviour is declared per slice in the Heart (`update: {mode, declared}` served by the projection): `patch` (default — only provided fields change) or `replace` (a partial body is an error naming what is missing).

---

