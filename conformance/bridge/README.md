# LaraSlice conformance bridge — core slices on a real SQL database

The versioned adapter the SliceContract bridge calls for
(`conformance/laraslice-bridge.md` in the standard's tree:
"standard declaration → **versioned adapter** → generated
LaraSlice slice"). It executes the standard's published
conformance vectors — **all nine slices** (Users, Auth,
Roles, Settings, Audit, and the Brownfield, Scope,
Selfservice and Export profiles), including the cross-slice
users × audit vectors — against a LaraSlice-hosted runtime
whose state is persisted in a real SQL database (MariaDB),
and is driven, unmodified, by the standard's own vector
runner.

## What runs where

- `adapter.php` — the runner-facing program (ADAPTER.md JSON
  Lines over stdio). Boots a Laravel application with LaraSlice
  installed (the same provider set as the framework's own
  `tests/TestCase.php`, via Orchestra Testbench), creates the
  bridge tables, and serves one process for a whole run.
- `src/BridgeCommon.php` — the shared machinery (C1 actor
  forms, C4 idempotency + RFC 8785 fingerprints, §7.1 MAC-bound
  cursors, §7.12 chain helpers), ported from the standard's
  reference runtime semantics.
- `src/UsersBridge.php`, `src/AuthBridge.php`,
  `src/RolesBridge.php`, `src/SettingsBridge.php`,
  `src/AuditBridge.php`, `src/BrownfieldBridge.php`,
  `src/ScopeBridge.php`, `src/SelfserviceBridge.php`,
  `src/ExportBridge.php`, `src/CrossBridge.php` — each
  slice's behaviour, ported from the same semantics.
- Persistence: bridge tables (`bridge_principals`,
  `bridge_profiles`, `bridge_credentials`, `bridge_sessions`,
  `bridge_tokens`, `bridge_idem`, `bridge_meta`,
  `bridge_entries`, `bridge_settings`) in the SQL
  database. After seeding and after **every step**, the world
  is written through to SQL inside a transaction and then
  **reloaded from the database** — observations are computed
  over what is actually persisted, never over a private
  in-memory copy. Each vector starts from truncated tables
  (an isolated world per vector, as the runner protocol
  prescribes). Values whose object-vs-array shape is
  observable (a json-typed setting, an audit diffs `{}`) are
  carried through the store by the adapter's extended codec,
  which restores non-empty objects as maps and the empty
  object as a distinct object value.

## Running it

```sh
# MariaDB up, database created once:
mysql -e "CREATE DATABASE IF NOT EXISTS slicecontract_bridge CHARACTER SET utf8mb4"

# From the standard's tree (SliceContract):
python3 tools/vector-runner/run_vectors.py --slice users \
  --adapter "php <framework>/conformance/bridge/adapter.php"
python3 tools/vector-runner/run_vectors.py --slice auth \
  --adapter "php <framework>/conformance/bridge/adapter.php"
```

Connection env (defaults in parentheses): `BRIDGE_DB_HOST`
(127.0.0.1), `BRIDGE_DB_PORT` (3306), `BRIDGE_DB_DATABASE`
(slicecontract_bridge), `BRIDGE_DB_USERNAME` (root),
`BRIDGE_DB_PASSWORD` (''), `BRIDGE_DB_SOCKET`
(/var/run/mysqld/mysqld.sock).

## Recorded result (3 Dec 2026)

- Users: **44/44 PASS** (vector set 1.9.0)
- Auth: **49/49 PASS** (vector set 1.10.0)
- Runtime: PHP 8.3.6 / Laravel 13.37 (Testbench host) /
  MariaDB 10.11.14.

## Recorded result (8 Dec 2026) — full suite

- **191/191 vectors PASS** in one unmodified-runner run:
  Users 44/44 (1.9.0), Auth 49/49 (1.10.0), Roles 9/9
  (1.2.0), Settings 13/13 (1.4.0), Audit 30/30 (1.9.0,
  including the four cross-slice vectors), Brownfield 10/10
  (1.5.0), Scope 14/14 (1.6.0), Selfservice 13/13 (1.8.0),
  Export 9/9 (1.6.0); must_reject class 10/10 PASS.
- Runtime: PHP 8.3.6 / Laravel 13.37 (Testbench host) /
  MariaDB 10.11.14.
- The full per-slice record, and every change this
  programme made, is in
  `laraslice-100-conformance-changes.md` in the LaraSlice
  work tree. As with the December run, this is a local run:
  the bridge claims stay **Experimental** until a durable
  evidence pointer exists (see below).

## Recorded result (9 Dec 2026) — Webhooks slice added

- **239/239 vectors PASS** in one unmodified-runner run,
  including the new Webhooks slice **18/18** (vector set 1.0.0,
  `src/WebhooksBridge.php`, world persisted as one meta document
  and reloaded after every step); must_reject class **36/36**.
- Runtime: PHP 8.3.6 / Laravel 13.46 (Testbench host) /
  MariaDB 10.11.14. Claims stay **Experimental**.

## What this does and does not establish

The run establishes that this bridge implementation conforms
to the published conformance vector sets for all nine slices
at the versions above (claims-taxonomy §5 wording: passage is
evidence over the cases in the set, nothing more). It does
**not** by itself promote the bridge claims in the standard's
manifest: under `spec/conformance-claims.md` §1, Candidate
requires the run to be recorded as a durable evidence pointer
(CI run, signed release artefact, or registry entry naming
the exact commit and tool versions). Until that recording
exists, the claims stay **Experimental**.

Boundaries, stated plainly:

- The bridge is an adapter layer at the framework's standard
  layer; it is not LaraSlice's shipped admin Users/Auth slices
  (different data model and vocabulary), and the run says
  nothing about them.
- The bridge manifest in the standard's tree still carries
  fixture results for Users and Auth only; recording the
  remaining slices there is release-assembly work for the
  standard's owner-gated process, not part of this run.
- Cross-slice vectors are covered only for the users × audit
  combination the published sets declare; any other
  combination fails loudly, never with a fabricated result.
- Rows are stored as whole-row JSON documents in SQL tables
  (the store pattern of the standard's own persistent
  runtimes); the SQL database is the durable record of every
  step, reloaded before every observation.
