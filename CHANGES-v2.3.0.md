# v2.3.0 — The Studio Release

Released 2026-12-10

**The Studio Release. The developer Studio was rebuilt around one shell with seven modes, a write path that can no longer edit the wrong slice silently, and an AI surface where agents propose and humans approve out of band. Every claim below was verified on live flows, not only unit tests.**

### Added
- **One Studio, seven modes** — Port, Design, Create, Manage, Plan, Operate and History in a single shell at `/laraslice/studio`; legacy studio URLs redirect in. Design is the single editor of record; Create is template/quick-start with "Open in Design" after Generate; Manage is the operational/data view and honours `?slice=` deep links; Operate reports health, backups, jobs, audit integrity and environment drift read-only; History is a real screen (HTML/JSON by content negotiation).
- **Draft → plan → apply** — edits become a classified diff (additive / destructive) before anything is written; destructive changes need typed confirmation; stale writes are refused by hash check; every action lands in an append-only action log.
- **Agent writes are two-phase with out-of-band approval** — an AI proposer never receives the confirmation token and can never approve its own proposal; proposer and approver are always different principals; a freeze switch blocks agent writes entirely.
- **AI copilot with honest routing** — built-in handlers answer only what they can answer completely (exact counts, slice facts incl. required-ness); design, advice, page-explanation and operations questions go to the connected provider. Every reply is labelled with its source in the bubble. A named slice that does not exist gets a plain not-found with a "did you mean" suggestion — never invented fields.
- **Local AI CLI seats as providers** — an already-authenticated local AI command-line subscription can serve as the copilot provider (argv-only subprocess, read-only sandbox, no API key stored by the framework), alongside the existing HTTP providers.
- **MCP read tools** — `search_slices`, `get_slice_history` and `get_slice_diff` join the existing toolset; write tools stay two-phase.
- **CLI `--format=json`** on core commands with coded, non-interactive-safe errors, so agents and scripts never hang on a prompt.
- **Provenance + SBOM** — generated files carry provenance hooks with a regeneration zero-diff gate; a CycloneDX 1.5 SBOM can be produced for the tree.
- **Operate safe actions** — audited backup drill and job/audit surfaces derived from declarations; no raw terminal in the browser.

### Changed
- **One naming rule** — module/folder names are kept exactly as typed; only the table name is pluralised, by one backend rule, round-trip tested.
- **Core slices are read-only in Studio** — extend via an app slice; mutation attempts return a clean 403/422 instead of partial writes.
- **Schema Studio write path is off** — it is a Design sub-view now; the divergent second editor no longer writes.
- **Studio absence posture** — Studio is a development surface: with it disabled, its routes do not exist (absence-tested); environment allowlist + production-DSN guard refuse to point Studio writes at production.
- **Mobile Studio tiers** — full / card-lite / desktop-gated heavy work; Design shows a desktop-recommended gate on small screens instead of a broken canvas.

### Fixed
- **Silent slice substitution** — opening Design/Manage for a missing slice rendered the requested label over a different slice's template, and Apply could write into the wrong slice. Missing slices are now a hard not-found with suggestions.
- **Generated-manifest dialect** — the blueprint validator rejected manifests the generator itself produced, breaking Design→plan for real generated slices; the dialect bridge accepts generator-owned keys while still rejecting unknown ones.
- **Overwrite apply could never publish** (rename logic), and domain-scope plans lacked classification — both found by real-flow testing, both fixed.
- **Empty buttons** — 31 icon-only/empty buttons restored with labels, gated by a CI scan.
- **Copilot partial answers** — multi-part questions collapsed into a single count/telemetry reply; routing now defers whole questions it cannot answer completely, and pure counts stay instant.
- **Settings boundary** — media/party settings now go through the sanctioned settings facade; remaining identity-cluster couplings are named, dated deferrals in the architecture test, not silent failures.

### Security
- **Operator note — legacy attachments:** attachments uploaded before the upload-hardening fix were stored on the **public** disk and remain reachable at their old URLs until the operator migrates them to the non-public disk. New uploads are validated (MIME + extension allowlists) and stored non-publicly with permission-gated downloads. Existing installs should treat migrating legacy public attachments as a pending operator task.
- **Secrets by reference** — secret literals in declarations are lint-rejected; confirmation tokens use HKDF-separated keys; privileged Studio access is bound to verified MFA.
- This framework has **not undergone an independent human security review** (see README, "Security review status").

## Verification

- Full suite: 1,544 tests / 8,221 assertions; the only failures are
  three environment-dependent git-status tests on a machine without
  git identity.
- Conformance reference and database bridge: 313/313 vectors,
  67/67 must-reject, 5/5 corruptions caught.
- Real-flow matrix: developer, super-admin, CLI and MCP flows run
  end to end, happy and unhappy paths, including agent
  self-confirmation refusal and out-of-band approval.
- Existing installs heal on upgrade: declarations written in the
  generator dialect (including live access-scope and directory-report
  declarations) now validate through the dialect bridge; no operator
  action required. See UPGRADE.md.

## Known limits

- No independent human security review or penetration test yet;
  required before any government deployment.
- Multi-node/load behaviour is not yet proven by a two-node smoke
  test.
- Local AI CLI seat answers can take over a minute; no streaming
  progress UX yet.
