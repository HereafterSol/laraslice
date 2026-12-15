# BlatUI Adapter Seam & Vendored Snapshot (Design System Step 4)

BlatUI is the **adapter-zero** default kit: it passes through
the same seams offered to any external design system
(DESIGN.md tier policy). It is not exempt, and it is
replaceable behind those seams without touching declarations
or slice views.

## The seams

1. **Tokens** — components consume canonical semantic
   variables only (`--background`, `--primary`, `--radius`, …),
   sourced from `design-tokens/tokens.json` (DTCG 2025.10,
   a Community Group specification, not a W3C Standard) via
   `tools/generate-tokens.php`. `blatui.css` `:root`/`.dark`
   is kept in sync by conformance test.
2. **Theme runtime** — `LaraSlice\Support\ThemeRuntime`
   (docs/design/THEME-RUNTIME-CONTRACT.md): dimensions,
   defaults, allow-lists, no-flash restorer.
3. **Components** — the blessed `x-ui.*` set
   (`conformance/ui/blessed-components.json`, 118). Quarantined
   components (279) are not published and carry no guarantees.
4. **Icons** — semantic registry `design-tokens/icons.json`
   via `IconRegistry`; views name `icon:*` roles only.
5. **sc-\* semantic layer** — `resources/assets/sc-design-system.css`
   (publish: `--tag=laraslice-design` → `resources/css/sc.css`):
   component+variant classes + the 7 layout shells
   (sidebar, topbar, horizontal, compact-sidebar,
   two-column-sidebar, dual-header, dark-sidebar) over the same
   tokens, with house fallbacks for standalone/single-file use.
   Dark = `.dark` class, never `data-theme="dark"`.

## Vendored snapshot manifest

`conformance/ui/blatui-vendored-manifest.json` pins the shipped
starter tree (`resources/stubs/starter`, what `slice:install`
publishes): per-file SHA-256 + bytes, file count, tree hash,
quarantine count, patch list (P1–P6 local modifications), and
provenance.

- Regenerate after any starter change:
  `php tools/generate-blatui-manifest.php`
- Verify (CI/test): `php tools/generate-blatui-manifest.php --check`
  — drift is a review event, not a silent overwrite: the diff
  is the upgrade/patch record.

## Provenance gaps (named, not papered over)

- **Upstream version unrecorded.** No BlatUI version, commit or
  tag exists in this repo; the snapshot is pinned by content
  hash. Record the true upstream version at the next vendor
  refresh — until then, no claim of upstream currency.
- **Upstream license notice absent** from snapshot files.
  The repository is MIT; if any snapshot file is
  upstream-authored, restore its notice before redistribution
  claims. This manifest asserts no upstream terms.

## Replacing the kit

A new kit supplies: token values for the canonical roles,
`x-ui.*` components (or an sc-* sheet), icon glyphs for the
registry, and theme-dimension selectors honouring the
ThemeRuntime attributes. Tier 2 (spec adoption) has no
JavaScript; any JS need is Tier 3 — consumer apps only, by
ADR, with bundle budget + a11y review (DESIGN.md).

## Classification & known gaps (agy review, Step 4)

BlatUI ships JavaScript in the starter, which DESIGN.md
Tier 3 normally forbids there. Classification: BlatUI is
the house adapter-zero kit, not a foreign Tier-3 adoption —
its JS is house-maintained behind the theme-store interface
(`$store.theme`: mode/base/preset/radius/font/fontHeading/
shadow/spacing/tracking/inputStyle/soul + set*/toggle/
randomize/reset/apply/isDark). A foreign kit with JS still
needs the Tier-3 ADR. Starter images are inventoried in the
manifest but not yet published by `slice:install`.
