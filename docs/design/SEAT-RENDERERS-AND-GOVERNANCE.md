# Seat Renderers, Blocks, Templates & Governance (Steps 6–9)

## Step 6 — Seat renderers (parallel, one contract)

19 primitives (button, link, input, textarea, select, checkbox, radio,
switch, field, badge, alert, card, dialog, tabs, table, toast, tooltip,
skeleton, spinner) render from one markup contract
(`data-primitive` / `data-state` / `sc-*` classes) on three seats:

| Seat | Artefact |
|---|---|
| HTML oracle | `resources/design-seats/html/gallery.html` |
| Blade | `resources/design-seats/blade/sc/*.blade.php` (28 files) |
| React | `resources/design-seats/react/ScPrimitives.jsx` |
| Flutter | `resources/design-seats/flutter/` (`sc_design` package: primitives 19/19, blocks 6/6, templates 3/3, shells 7/7 — Round 2 WS5 + Round 3 Item 4) |

Gate: `node tools/design-seat-census.mjs` — primitives/blocks/templates/
shells parity 14/14 seat-kind checks (9 web + Flutter 19/6/3/7 + CSS shells); buttons 19 and states 11 identical on all
three seats (headings differ by design: gallery chrome). JSX compile
verified with esbuild. Contract index: `resources/design-seats/contract.json`.

## Step 7 — Blocks (6) + templates (3)

Blocks: KPI row, data-table toolbar, form section, empty state, alert
banner, settings panel. Templates: dashboard, list, settings — composed
only from the 19 primitives + tokens (`resources/design-seats/sc-blocks.css`
loads after `sc-design-system.css`; no utility dependency). Same three
seats, same census.

## Step 8 — Theme Studio unify

One editor UI everywhere: `resources/theme-editor/theme-editor.html` is
md5-identical to the standalone `theme-editor-v3.html` and the React-seat
copy. The Blade Studio (`settings::theme`) now embeds it via
`GET /admin/settings/theme/editor` (`ThemeWebController::editor`), which
injects a server-save bridge at serve time — the shipped file itself is
never modified, so the md5 gate holds. Save posts the editor's
`design.slice.yaml` to `POST /admin/settings/theme/design`
(`saveDesign`): same permission as theme save
(`settings.theme.edit`/`settings.edit`), shape-checked
(`design:` + `tokens:`, ≤64 KB, else 422), stored as Setting
`theme.design_yaml`, returns SHA-256 + bytes. Full schema validation
stays with the design-profile pipeline (15-seed schema), not this endpoint.

## Step 9 — Release / governance

### Version policy (per artefact, independent lines)

| Artefact | Versioning | Breaking change |
|---|---|---|
| design schema (`design.slice.yaml`) | frozen file per version; new `$id` + `spec.version` | new schema file, old stays valid |
| token pipeline | algorithm version pinned in declaration | bump algorithm, regenerate, golden vectors |
| `sc-*` CSS + blocks sheet | semver on class contract: rename/remove = major, add = minor | migration fixture + deprecation window ≥1 minor |
| seat renderers | contract.json version; census must pass | primitive rename = major on all seats together |
| BlatUI adapter snapshot | content-hash pin (below) | vendor refresh = review event, three-way diff |

Deprecation: announce in CHANGELOG + docs one minor before removal;
migration fixture ships with the announcing release, not the removing one.

### Migration fixture

`conformance/ui/design-migration-fixture.json` — a v0.1→v0.2 rename-map
fixture (class + data-attribute renames, before/after markup) that any
future codemod must satisfy; today it is the recorded shape, no codemod
is claimed.

### BlatUI upstream version record (searched 11 Dec 2026)

Searched: framework + Certifusion `package.json` / `package-lock.json` /
`composer.json`, starter file headers (`blatui.css`, `blatui-core.js`,
component blades). **No upstream version, commit or tag exists anywhere**
— BlatUI is not an npm/composer dependency; it is a vendored snapshot.
Record of truth remains `conformance/ui/blatui-vendored-manifest.json`:
142 files, tree SHA-256 pinned, patches P1–P6, `version_pin: null`,
upstream license notice absent (named gap). Recording the true upstream
version at the next vendor refresh is a release blocker for any claim of
upstream currency. No version was invented to fill this record.

## NOT CHECKED

- Flutter real-font/phone visual (goldens are Ahem test font), React seat rendered in a browser
  (compile + census only), Blade seat rendered through a live Laravel
  app (plain-HTML subset verified; Studio embed not browser-verified
  in this run), screen-reader pass on new blocks, RTL screenshot,
  dark-mode screenshot of the gallery, visual-regression CI.
