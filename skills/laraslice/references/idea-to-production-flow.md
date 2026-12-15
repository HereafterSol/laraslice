# Idea → Production Flow (Flow A fresh-zero · Flow B porting)

Executable checklists. Source: SliceContract Production Standard Programme
Plan (13 Dec 2026) §3–§4. Rules that govern every step: census from source,
never memory · HTML seat = interactive contract specification, **not**
production (say so to the client) · one production seat first · Done/Left/
NOT CHECKED with denominators on every report · no step is "done" without
its gate evidence named. Tick a box only with the artefact in hand.

## Flow A — fresh-zero (client has only an idea)

- [ ] **A1 Idea intake.** Structured discovery: whose problem, who pays,
  first narrow workflow. Gate: one-page problem statement signed by client;
  "everything" scope explicitly rejected; paid-discovery go/no-go recorded.
- [ ] **A2 Research census.** Competitors, regulations, existing tools;
  40+-year expert roles, every angle (owner rule: hint ≠ scope).
  Gate: R&D note + risks list; unknowns named, not assumed.
- [ ] **A3 Declaration draft.** First narrow workflow as declaration:
  entities, roles, states, permissions, design tokens (`sc-*` roles).
  Gate: declaration validates; invalid fixtures are rejected (must-reject
  vectors pass); every rule has a fixture ID.
- [ ] **A4 HTML-seat prototype.** 1 HTML file + zip of real slices + PWA,
  deterministic fixture data, "Prototype Mode" banner, zero secrets.
  Gate: **client validates the workflow by hand** (human acceptance —
  census pass alone is not acceptance); twin census recorded; phone check.
- [ ] **A5 HTML-phase tools.** AI/MCP/CLI/IDE edit the declaration only:
  validate → diff → plan → apply, approval + audit on every change.
  Look settled with `sc-*` tokens/presets (theme editor deferred).
  Gate: no change applies without fixtures + permission tests green;
  contrast gate green (`tools/check-sc-contrast.py`).
- [ ] **A6 Production-seat compile.** Same declaration emits the whole
  portal on the chosen seat: auth, routing, nav, audit, jobs, migrations,
  deployment manifest. Hand-written pages = zero, or counted as debt.
  Gate: conformance parity; server-side RBAC + IDOR negative tests;
  eject test (clean framework project, fixtures pass without runtime).
- [ ] **A7 One-click deploy.** Signed package, env config, backup/restore,
  rollback path. Gate: an operator who is not the original developer/AI
  can deploy, diagnose, restore and upgrade from the runbook alone.
- [ ] **A8 Live + operations.** Real users/data, monitoring, incident
  response, named support owner. Gate: UAT sign-off; SLO report exists.
- [ ] **A9 Additions.** New slice → declaration → HTML preview → gates →
  port → deploy. Project code lives in typed escape-hatch slots and
  survives regeneration. Gate: regression gates on every release;
  declaration versioned inside the artefact; day-2 sync = contract-owned
  core + escape slots, never two-way merge.

Stop rules (A): A4 client rejection → back to A1/A3, never patch the
prototype into production. A6 hand pages >0 → debt ledger entry with owner
+ expiry, or the compile is not done. Any "nearly production" wording about
the HTML seat → correct it in the same message.

## Flow B — porting (existing system → our standard)

- [ ] **B1 Source census.** Old system end-to-end: modules, screens,
  workflows, rules, data, undocumented customisations. Screenshots are
  leads, not evidence; walk the source. Gate: census checklist complete,
  every item counted; rendered-DOM field inventory reconciled with source.
- [ ] **B2 Declaration.** Census → declaration + business-rule fixtures.
  Gate: every rule has fixture ID + acceptance test; gaps declared as
  unsupported/partial in the truth ledger, never silently dropped.
- [ ] **B3 HTML-seat design baseline.** New design on HTML seat, old vs new
  side-by-side contact sheet (working width + ~390px, light/dark/RTL where
  relevant). Gate: client approval = design baseline; Δ0 visual gate on
  agreed rows; deviations only via change control.
- [ ] **B4 Port compile.** Declaration → chosen seat(s), whole-portal emit.
  Gate: twin census + functional census; hand-written pages zero or debt-
  ledgered; behaviour parity (golden event traces) outranks pixel parity.
- [ ] **B5 Data migration.** Extract → transform → load; hash reconciliation
  per object; pilot (10%) → full → delta; rollback plan rehearsed.
  Gate: zero-data-loss proof + reconciliation report. Hash proves byte
  parity; mapping correctness is validated separately (sampled records
  checked by a human who knows the domain).
- [ ] **B6 Parallel run + cutover.** Old and new side by side; movements
  reconciled between them. Gate: pilot exit criteria met; zero S1/S2
  defects; retirement sign-off before the old system is switched off.
- [ ] **B7 Operations.** As A8/A9. Gate: SLA/SLO report; support owner named.

Stop rules (B): census incomplete → B2 does not start. Reconciliation
mismatch → cutover does not proceed, however small. Source system with
real client data is never deleted/reset as part of a port.

## Every report, both flows

Verdict first · Done (with counts/gates) · Left · NOT CHECKED (named,
never rounded up) · visual claims carry a contact sheet + rehearsal note
(compared-against, widths/states, gate result) or are marked NOT CHECKED ·
AI is a replaceable client: the fixture suite must pass with AI off.
