---
name: laraslice-port
description: Port an existing system onto LaraSlice — legacy analysis, composition mapping, the porter workflow, schema closure, and the Replica Protocol with its five gates in plain names (Structure, Data, Furniture, Tasks, Visual). Use when the user is migrating, reverse-engineering, or replicating an existing application (Laravel or not) with LaraSlice, or asks about replica status. Load the `laraslice` core skill first; use `laraslice-start` instead for a brand-new project.
---

# LaraSlice — Porting an Existing System

**Load first:** the `laraslice` core skill (the trilogy,
the fields story, the concepts map). This skill is the
porting door only: analyze → compose → port → prove with
the five gates. Replica status is quoted ONLY from the
port's `REPLICA-STATUS.md` — the lowest gate is the status.

This file is the **core**: the happy path, the gates, and
the non-negotiables, sized to load always (≤5K tokens).
Depth lives in `references/` beside it — load a reference
only when the step you are on names it. Nothing was
deleted in the restructure; every original section has
exactly one home in the map at the bottom.

## The happy path (follow it in order)

1. **Analyze the source where it runs.** Inspect the
   running program, not screenshots: schema graph, routes,
   controllers, permissions, seeders, the navigation as
   rendered. One behaviour per investigation; a prediction
   before inspection; a check that can prove you wrong.
   Produce `porting-architecture-plan.json` before any
   generation. Recon also decides the port's **scope**
   (in / skip-with-reason / undecided — undecided scope is
   an explicit owner-decision line, never a late surprise),
   records a **size class**, and creates the port's single
   checklist, `porting/port-matrix.csv`, from extraction —
   including a **behaviour inventory**: the source's
   controller behaviours (defaults, computed writes,
   document builders, custom actions) as matrix rows, not
   passive notes. → `references/extraction-workflow.md`
   (§12–14), `references/enterprise-and-analysis.md`
   (§16.5 AI-first analysis), `references/port-matrix.md`.
2. **Compose the declaration.** Map the source onto
   Mind/Body/Heart: domains and slices from the source's
   own bounded contexts (siblings vs sub-tables decided
   per table), fields only in the Heart, UI intent in the
   Body. Follow the source — for replicas, the source's
   rendered behaviour is the specification (fidelity
   mandate, §16.5.1). → `references/extraction-workflow.md`
   (§12 steps 2–7), `references/ui-contracts.md` (§17).
3. **Port.** On a FRESH target, first run
   `php artisan slice:install` — it seeds the framework
   infrastructure (roles, permissions, the super admin)
   the porter expects to exist; porting into an empty
   application without it fails on missing tables. Then
   `php artisan slice:port` with the source database
   named explicitly (`--source-database` + credentials,
   or `--source-connection`): inspection reads the LIVE
   database as the schema source of truth and only falls
   back to migration files when no connection is given —
   a migrations-only inspection can misread consolidated
   migration files, so treat the live connection as part
   of the command, not an option. Then schema
   closure (`slice:derive-schema-closure`), navigation
   derivation (`slice:derive-navigation`), and the
   slice-aware data import — referenced lookup/settings
   tables included, identity remapped by natural key,
   role grants carried by name translation.
   Non-Laravel sources (legacy PHP, SQL dumps) have their
   own intake. → `references/enterprise-and-analysis.md`
   (§15.3, §16.11–16.13),
   `references/non-laravel-and-manifests.md`.
   **Reconcile permissions before calling anything
   converged:** run the matrix pass
   (`slice:port --permissions --source-*`), review
   `porting/permissions.yaml`, paste its club drafts
   into the Mind (`porting/system.yaml`), then
   `php artisan slice:drift --fix` to grant the roles
   what their clubs promise. A fresh port's drift errors
   are this unreconciled backlog, not noise — convergence
   (step 4) requires `slice:drift` at zero errors AFTER
   the reconciliation. Declared permission actions are
   `view / create / edit / delete`; source verbs are
   translated into that vocabulary by the matrix pass.
4. **Prove with the five gates** (below), in the
   **diff loop**: port → diff (gate runs + matrix score +
   layout diff) → fix at the layer → re-diff, until the
   missing list is empty or owner-carried. The porter run
   itself now emits a **fidelity scorecard** (a durable
   artefact scored in the matrix's own vocabulary —
   declaration coverage, relation census, drift state) —
   quote the scorecard beside the matrix, and treat a
   degraded re-score as a failing gate, not commentary. Fix every
   residue at its own layer — kit / pattern / declaration
   / generator — never per-page. Defects carry severities
   S1–S4; an open S1/S2 blocks any shippable claim, and
   only reproduced defects are reported. Record the
   outcome in the port's `REPLICA-STATUS.md` — gate
   verdict first, the matrix **score line** beside it;
   that file is the only quotable status. →
   `references/replica-protocol.md`
   (§22, full text + runbook),
   `references/verification-gates.md` (§18),
   `references/port-matrix.md`.

   Two run-book facts the gates depend on: the port's
   migration run is **preflighted** — every CREATE is
   estimated against the InnoDB row-size limit before
   anything migrates, and an over-limit table stops the
   run up front with the remedy named (split the slice, or
   convert the longest varchar columns to text); never
   hand-run a partial migrate around it. And
   `slice:portability` reports machine-readably with
   `--format=json` — quote its findings from the JSON, not
   the console table.

## The five gates (plain names first)

Status = the LOWEST unverified gate, on a declared scope.

- **S — Structure.** Does the declaration cover the
  source's shape? Schema closure diff = 0; every table,
  column, and relation the source uses exists in the
  port's manifests. (Port-local remediation is not a
  framework capability — say which one you have.)
- **D — Data.** Do the values match? Row counts and
  spot-joins by natural key (email, codes) across every
  shared table — including the slice-less lookup and
  settings tables the import is prone to skip.
- **F — Furniture.** Do the surfaces carry the source's
  elements? Directory columns, hubs and their tabs,
  widgets, the shell — navigation, buttons, page titles —
  audited element by element, shell FIRST (a surface is
  not converged while its shell is raw).
- **T — Tasks.** Can real users do real work? Per-domain
  journeys for each persona (admin and employee at
  minimum), values asserted on screen, edits round-trip
  without silent data loss.
- **V — Visual.** Does it LOOK like the source? For a
  replica port this gate is literal (§19B tolerances):
  same kit decision (house vs replica is declared in the
  Mind — `design.kit`), same layout, same values in the
  same places, screenshot pairs as evidence.

Converge = `slice:drift` zero errors + the gates.
Never self-report; a percentage headline always carries
its declared scope ("benchmark-converged" and
"whole-port partial" are different claims). The port's
`porting/port-matrix.csv` score (must 3 / should 2 /
could 1, partial = ½, skips excluded) prints beside the
gate verdict in REPLICA-STATUS — the legible number,
never a verdict upgrade: a port can score 94 and still
stand at its lowest gate.

## Maturity gates — declaration-first ports on any stack (Tilawat v1→v2 test, Dec 2026)

A port built from a written declaration alone (no shared
implementation layer) was measured against its source and
failed design parity while passing every functional gate.
These gates are now mandatory for any declaration-first
port, Laravel or not; a port that skips one reports that
layer **unmeasured**, never passed.

- **Census from source, never from memory.** Every census
  item carries a source reference (file, surface, capture).
  An unverified item is marked, never silently included or
  excluded. A census written from conversation produces a
  confident, wrong declaration.
- **Four layers per slice — Mind · Body · Heart · Soul.**
  Mind = spec, rules, vectors. Body = token tables
  (verbatim values, light/dark pairs) + shared component
  recipes (variants, contracted sizes, shells) + per-section
  composition. Heart = intent (the source's own heart files
  where they exist). Soul = invariants no port may change.
  Conformance is scored per layer, separately.
- **The Body travels as code, not prose.** Token tables and
  the shared recipe layer are ported verbatim or consumed
  from the stack's implementation package; a port whose
  sections hand-write their own buttons/cards drifts in
  every section at once. Where a stack has no implementation
  package yet, building it is step zero of the port.
- **Design is data.** Tokens + recipes + composition are
  declared as data, never as one implementation's
  screenshots. Same-stack ports may claim pixel parity;
  cross-stack ports claim design conformance (same values,
  recipes, composition, states — measured by computed-style
  equivalents per platform). Gate V's inputs are the project's
  `design.slice.yaml` (core §30) — one design gate, fed by the
  contract, not two overlapping ones.
- **Reference replica is opt-in.** When the source is a
  single-file/register app, extract conformance fixtures
  directly from the source first. Building a Reference Seat
  replica before LaraSlice is justified only when UX or the
  domain model is being redesigned — otherwise it is a double
  rewrite. Legacy records never enter Tier 0; anonymize or use
  synthetic seeds (core §30 PII boundary).
- **Three scores, always separate:** Functional · Data ·
  Design. "100%" is forbidden unless all three are measured
  and passing on the declared scope; the lowest is the
  headline.
- **The declaration is machine-checked.** A linter
  cross-checks declaration constants against the canonical
  dataset manifest (counts, boundaries, totals) — a wrong
  constant caught by hand once is a linter rule forever.
  A performance budget (initial bytes, data weight, cold
  launch) is a declaration vector that can fail the build.
- **The declaration ships inside the port,** versioned —
  "built per declaration X vY" must be auditable from the
  artefact alone.
- **Migration is a blob-by-blob checklist.** Every state
  blob is named, carried, and read back; the gate is
  derived-state equality with the source (position, counts,
  streaks, banks), and any blob the target model cannot
  hold is reported as un-migratable — never silently
  dropped.

## Non-negotiables

- **Zero hardcoding in the framework.** Anything the
  porter or a gate needs to know about a source system
  is derived, declared, or recorded as a deviation —
  never baked into framework code (§16.1).
- **Code-first ground truth.** The running source and
  its code are reality; documents about it are context.
  When they disagree, the code wins and the document is
  corrected.
- **Fix at the layer that owns it.** A miss found on one
  page is a kit/pattern/declaration/generator fix, so
  the next port inherits it. Per-slice CSS and one-off
  patches are forbidden.
- **Deviations are the owner's call.** Record them in
  the port's deviation register; never self-approve.
- **Status comes from `REPLICA-STATUS.md`** — rendered
  truth, extraction counts labelled separately, subsets
  never counted as full-suite results.
- **Evidence is recorded, not remembered.** Journey
  gates write `porting/evidence/<suite>.json` (per-check
  pass/fail, unique ids, a timestamp); `slice:conformance`
  measures the port by that evidence and fails on a
  recorded failure — REPLICA-STATUS cites the evidence
  file, never the other way round. Declaration changes
  are ledgered automatically (`slice:history`, recorded
  by slice:cache and slice:sync), and
  `slice:sync --dry-run` is pure: it reports, it never
  writes.

## Reference map (load on demand)

| When you are… | Load |
|---|---|
| Starting the analysis; planning the migration phases; about to suggest code | `references/extraction-workflow.md` (§12–14) |
| Facing taxonomy/tenancy questions; doing AI-first source analysis; porting data; hardening RBAC | `references/enterprise-and-analysis.md` (§15–16) |
| Declaring UI; chasing composition or appearance parity; wiring list/page contracts | `references/ui-contracts.md` (§17, 19, 19B, 20, 21) |
| Running real-usage journeys or preparing a release | `references/verification-gates.md` (§18) |
| Running the Replica Protocol end-to-end | `references/replica-protocol.md` (§22) |
| Scoping the port; building or scoring the port matrix; the behaviour inventory | `references/port-matrix.md` (+ `tools/port_matrix.py`, `tools/layout_diff.py`; run `tools/selftest.py` once per machine) |
| Porting a non-Laravel source, or working YAML-only | `references/non-laravel-and-manifests.md` |
