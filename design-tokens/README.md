# Design Tokens

**Canonical source:** `tokens.json` — our own versioned semantic-role
vocabulary (`color.background`, `color.primary`, …), serialised in the
**DTCG format**. Language precision (C10 U2): DTCG is a W3C *Community
Group* specification, stable draft **2025.10** — it is **not** a W3C
Standard, and no document here may call it one.

## Pipeline

```
tokens.json ──► php tools/generate-tokens.php ──► tokens.generated.css
                     │                                (CSS variables,
                     └─► contrast gate (OKLCH pairs)   :root + .dark)
```

- Colour normal form is **OKLCH** (C10 U9); dark values ride in
  `$extensions['com.laraslice.mode'].dark`.
- Radius is a **themeable token** (C10 U10), declared default
  `0.25rem` (4px). The Theme Customizer's unset-default matches it.
- `resources/stubs/starter/css/blatui.css` remains the shipped sheet;
  a conformance test keeps its `:root`/`.dark` colour variables in sync
  with the generated output (one vocabulary, checked both ways).

## Semantic icon registry

`icons.json` is the canonical icon registry (C10 U5). Application
and slice views reference LaraSlice names only (`icon:download`,
`icon:next`, …); the registry maps each name to the current
adapter glyph and records whether it mirrors in RTL. The
`x-ui.icon` component resolves names through
`LaraSlice\Core\Ui\IconRegistry` — the single adapter seam.

## Generated DESIGN.md

`DESIGN.md` at the repository root is **generated** by
`php tools/generate-design-md.php` from `tokens.json` +
`icons.json`. Never edit it by hand; change a source and
regenerate.

## Importing external systems

`mappings/<system>.json` maps a foreign vocabulary onto our roles.
`php tools/import-tokens.php <external.json> <mapping.json> <out-dir>`
emits mapped tokens **plus a loss report**: unmapped tokens are named
and preserved under `$extensions`, never silently dropped.

**Status:** the Material mapping table exists as data; the first real
import is **deferred** until the internal conformance gates exist
(programme ruling). Tier labels follow C10: they are derived from
testable capability manifests, not from the import mechanism.
