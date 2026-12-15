# CLI + MCP core surface (WS3)

Census from source, 13 Dec 2026 (brief numbers were stale):
**67 artisan commands** registered by the provider (66 before
WS3 + `slice:rollback`); `--json` flag existed on **0**,
`--format=json` on **23**. MCP (`laraslice:mcp`) had **13
tools** (not 10), 6 of them write tools already two-phase.
After WS3: **19 MCP tools**.

## The twelve core commands

Defined in `src/Support/CoreCommands.php`. Nothing was removed
or renamed; these twelve are the supported core loop and each
accepts `--json` (one JSON object on stdout; `--format=json`
still works where it existed):

| Role | Command |
|---|---|
| init | `slice:install --json` |
| validate | `slice:blueprint:validate --json` |
| draft | `slice:plan:draft --json` |
| diff | `slice:diff --json` |
| plan | `slice:blueprint:plan --json` (SHA-256 `plan_hash`) |
| apply | `slice:blueprint:apply --plan-hash=… --yes --json` |
| emit | `slice:make --json` |
| sync | `slice:sync --json` |
| verify | `slice:verify --json` |
| eject-check | `slice:portability --json` (audit only — true eject is not yet a command) |
| rollback | `slice:rollback --last-apply --yes --json` |
| index | `slice:index --json` |

Honest gaps: no true `eject` command yet.

## Round 2 WS4: deploy + --json expansion

Census after WS4: **68 commands** (67 + `slice:deploy`),
`--json` on **64/68** (before: 12/67). Tier A = native
structured payload (core 12 + 17 non-core); Tier B = generic
envelope `{success, command, exit_code, output[]}` (34).
Named exceptions (4): `laraslice:mcp` (stdio protocol),
`slice:wizard` + `slice:port` (interactive), `slice:audit-export`
(JSON-lines SIEM stream). Denominator asserted in
`CliJsonExpansionTest`.

`slice:deploy` is the one-click deploy: dry-run plan +
preflight by default (writes nothing), `--yes` snapshots a
release, switches the `current.json` pointer atomically,
runs the restore drill as a hook and auto-rolls-back on
drill failure; `--rollback` is hash-verified,
`--restore-drill` runs alone. Targets: `local`;
`server` (Round 3 Item 4 — SSH/rsync to `--host` +
`--remote-path`, key/agent auth only via BatchMode, same
snapshot/pointer/drill discipline on the remote);
`local-dir` (the identical server path against a local
directory — the fake/localhost proof target). Unknown
targets are refused with `E_TARGET_UNSUPPORTED`, bad
server config with `E_TARGET_CONFIG` — never faked.
CI gates: `.github/workflows/ci.yml` job `cli-evidence`;
foundation tree has `foundation-ci.yml` + local evidence
runner `ci/run_local_evidence.py` (hash manifest). Nothing
pushed — publication tap is the owner's.

Every blueprint apply (CLI or MCP) is journalled
(`ApplyJournal`, `laraslice.ai.apply_journal_path`, default
`storage/app/laraslice/apply-journal.json`) so the last apply
can be undone. Rollback removes only the journalled slice
directory and refuses when the apply ran migrations.

## MCP declaration loop

Read-only, immediate: `declaration_validate`,
`declaration_draft` (writes nothing), `declaration_diff`,
`declaration_plan` (returns `plan_hash` + classification).

Write, two-phase with out-of-band approval by a different
principal (Decision 13, same gate as the other write tools):
`declaration_apply` and `declaration_undo`.

Apply is hash-pinned: it requires the exact `plan_hash` from
`declaration_plan`; any blueprint/target/classification change
changes the hash and apply refuses. Safe operation class only:
new slice (no conflict), non-DESTRUCTIVE classification, files
only — migrations are never run from MCP. Apply and undo each
write an audit entry (`declaration.apply` / `declaration.undo`)
and a journal transition.

Blueprint input for the declaration tools: inline `blueprint`
object, `blueprint_yaml` string, or `path` inside the app root
(paths outside the app are refused).
