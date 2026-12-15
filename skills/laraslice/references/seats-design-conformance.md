<!-- On-demand reference for the laraslice skill. Moved verbatim from SKILL.md core on 11 Dec 2026 (context-budget split: core <= 49,152 B). Canonical home: skills/laraslice/references/seats-design-conformance.md -- edit here, not in a mirror. -->

## 30. Seats, design contract, conformance fixtures

One declaration set, many **seats** (runtimes that implement it).
Three axes, never collapsed: **role** (Reference Seat =
validation, target seat = production, test adapter), **runtime**
(`singlefile-alpine`, LaraSlice, React, Flutter…), and **data
tier** by trust boundary — Tier 0 synthetic reference, Tier 2
multi-tenant production. (Tier 1 local single-operator is
deferred until key/backup/PII rules exist; never claim an
"encrypted vault" without them.) A seat is *registered* only
with an adapter, declared capabilities (incl. what it does NOT
support) and a runner-generated conformance report stamped with
commit + contract + fixture-suite versions — never hand-edited
status. Planned seats are proposed, not registered.

**PII boundary (mechanical, not prose).** Tier 0 carries
synthetic data only: `synthetic: true` assertion, PII-pattern
lint in validation, and a visible "SYNTHETIC DEMO — NO REAL PII"
watermark + build metadata in every exported file. A client
asking to "see it with our real people" in a demo is refused or
moved to Tier 2 — a shareable file is never a system of record.

**Design contract.** `design.slice.yaml` is the single upstream
source for look and layout; LaraSlice Soul/Body derives from
it (no dual truth). It declares semantic intent — tokens,
component/state census, size classes (compact/medium/expanded/
wide), role navigation, a11y (WCAG AA), RTL/text-expansion,
print/export — and each seat maps intent idiomatically via an
adapter (web tables vs Flutter list-detail are both conformant
if hierarchy and behaviour hold). Token/census/overflow checks
automate; contact sheets are human review evidence, not a gate.
A seat inventing its own layout fails; a documented, accepted
deviation does not.

**Conformance fixtures.** Versioned JSON (`schema_version`,
`contract_ref`, `synthetic: true`): `evaluate` (rule input →
expected output), `transition` (seed + actor + commands →
expected state/error code), `roundtrip` (export→import semantic
equivalence). Canonical types: ISO-8601 UTC dates, integer
minor currency units, stable error codes; explicit `today`,
never wall clock. Rules live in a DOM-free pure engine module
per seat; a standard adapter (reset/seed/act/execute/snapshot)
runs the same fixtures everywhere. Active fixtures pass 100%;
unresolved cases are `open_decision` — a partial match (e.g. a
78% seed) is a documented baseline observation with its
denominator defined, never a pass threshold. Baselines are
human-reviewed: AI proposes fixtures, never rewrites them to go
green. `compile_static_preview`, when it exists, compiles the
structural shell + tokens + persistence + seed harness — not
bespoke rule engines — until a declarative rule grammar exists.

**Distribution & sync.** Zip/folder = builders; single `.html`
(zero external requests, inlined assets, storage fallback with
a persistence banner under `file://`/WebViews) = shareable
demo; hosted PWA link = real deployment. Sync ladder:
import/export → hosted sync. QR is pairing/token handoff only,
never bulk sync; browser Bluetooth/Wi-Fi sync is not promised.

**Sequencing.** Contracts + CLI runner first; MCP
validate/run tools second; Studio/Copilot surfaces last, with
on-demand context (pointers by default, full contracts fetched
via tools) — never always-injected registry dumps.

**Admin Mode (owner directive 10 Dec 2026 — every seat, LaraSlice
included).** Framework/core slices and system settings live behind
ONE mode switch at the top of the sidebar (segmented Business|Admin,
permission-gated visibility). Business mode shows the core business
sidebar only; Admin mode shows a separate grouped system sidebar
(People & Access: Users, Roles & Permissions · System: Platform
settings, Workflows, Audit log · Data: import/export, backup,
danger zone). Mode is always visible (ADMIN MODE badge + accent +
breadcrumb + Return to Business); entering Admin mode is
audit-logged; mode resets on logout. Business settings stay in
Business mode, system settings only in Admin mode, personal
preferences in neither (user menu). School/tenant admin gets a
scoped Admin mode; staff roles see no switch. In LaraSlice this is
the standard admin shell every generated app inherits — core slice
screens render in the project's design tokens, never a foreign
admin theme.

**Canonical twin gate (MANDATORY — owner, 10 Dec 2026, after repeated
twin drift).** Every multi-seat project carries ONE machine-checkable
golden spec (`canonical-twin-spec.json`): tokens, shell/nav/icons,
landing, every page heading/subtitle/columns/buttons exact strings,
KPI/seed values, Admin Mode groups, version-label rule. No seat
ships without (1) twin-check PASS on its rendered text/HTML dump
(per-item PASS/FAIL; core FAIL = no ship) AND (2) side-by-side
screenshots of EVERY page vs the canonical seat, diff zero or named
with an owner decision. Builder briefs MUST attach the canonical
spec + design slice; a brief without them is invalid. Invented
design, icons, wording or data = conformance FAILURE, however good
it looks. Visible version label in the UI; bump version on every
deliverable change; never reuse a filename for changed content.

**Spec from census, never memory (owner, 11 Dec 2026 — HTML kuch, React
kuch, LaraSlice kuch).** The golden spec's page census is GENERATED by
rendering the canonical seat and dumping every page (headings, button
labels WITH COUNTS, filter/input placeholders, columns, KPIs, forms —
incl. Admin screens and Inspector Mode). Hand-writing spec strings from
memory is how filters/buttons silently vanish on other seats while the
gate passes. Gate = twin-check (strings) + twin-check-v2 (per-page
census: heading presence, exact button counts, inputs) on a rendered
census of EVERY seat + side-by-side contact sheet (every page x every
seat). Any element added to the canonical seat enters the census in the
same change; a seat that cannot match a census item names it as a
deviation with owner decision — never silent.

**Always latest PHP for new projects (owner rule, 11 Dec 2026):**
a new LaraSlice project starts on the latest stable PHP (8.5 as of
Dec 2026; composer `"php": "^8.5"`), latest Laravel, latest
LaraSlice — never on an older PHP because a VM/host default lags.
Install latest PHP side-by-side and call it explicitly; existing
apps keep their runtime. If production hosting cannot offer the
latest PHP, that is a named blocker, not a silent downgrade.
Framework itself stays broadly compatible (`^8.2`) so existing
installs are not broken; the rule binds new project scaffolds.

**Core-first improvements (owner rule, 11 Dec 2026):** every
improvement to a core capability (auth, passkeys, MFA, users,
settings, …) is built in the LaraSlice core FIRST — with its config
toggle, tests, and docs — and projects then FETCH it through a
version update plus the project's gate (tests, conformance,
twin-check where UI is affected). Never build a core improvement
project-only: a project may only wire/configure what core ships
(e.g. its own login view calling core endpoints, `passkeys_enabled`
/ `home_url` config). If a project needs core behaviour core lacks,
the work order is: core change → core tests → project
`composer update` within its pin → project wiring → project gate.
Project-only core improvements are drift and will be lost on the
next update by design. Worked example (11 Dec 2026): passkeys
already existed in core (WebAuthn service, routes, settings,
lockscreen); the missing enable toggle
(`laraslice.auth.passkeys_enabled`, env
`LARASLICE_PASSKEYS_ENABLED`, default true) and `auth.home_url`
were added to core with tests, then Certifusion fetched via
`composer update hereafter/laraslice` and only added the button +
JS to its custom login view.

**Crypto-agility (owner rule, 11 Dec 2026; SliceContract §7.17
experimental profile):** algorithms are DECLARED in config,
never hard-coded in application code — password driver from
host `hashing.driver`, cipher from `app.cipher`, integrity hash
+ PQC successors + harvest-sensitive classes + key-rotation
interval + PQC-ready-TLS flag under `laraslice.auth.crypto`.
`LaraSlice\Core\Security\CryptoAgility::findings()` names every
undeclared item; undeclared is a finding, never silence, and
no silent downgrade outside a recorded migration window.
Projects declare their posture in config after fetching core;
hosting selection records the PQC-ready TLS criterion or names
its absence as a blocker.

**Identity hardening + social sign-in (owner rule, 11 Dec 2026;
SliceContract §7.19 experimental):** social/OIDC providers are
core config toggles (`laraslice.auth.social`, Google preset,
OFF by default; projects opt in). Unverified federated email
is never stored/linked; linked login honours confirmed 2FA;
OTP codes never logged; provider failure returns to sign-in
with a named error, never bare 500; endpoints deny-by-default.
Every seat publishes a verification matrix (build/runtime/
device verified, NOT CHECKED named). Generate-build-boot smoke
script ships with the project.

---

