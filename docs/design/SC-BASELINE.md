# sc-* Design System — Phase 0 Baseline (WS5, 13 Dec 2026)

Status: **baseline frozen for Phase 0** (tokens + primitives + RTL logical
+ WCAG AA). Theme **editor deferred** (programme ruling); static presets /
variable swap only. Debt L17 moves Experimental → Baseline; it is not
"production-proven" until a project ships on it and phone visual QA passes.

## Census (from source, 13 Dec 2026 — denominators, not adjectives)

| Surface | Count | Source of truth |
|---|---|---|
| Semantic tokens | **52** (38 colour roles light+dark, 1 radius, 3 font, 8 motion, 2 layout) | `design-tokens/tokens.json` (DTCG 2025.10, OKLCH) |
| Icons | 180 names, RTL-mirror flag per icon | `design-tokens/icons.json` |
| `sc-*` classes | **85** (main sheet + blocks sheet) | `resources/assets/sc-design-system.css`, `resources/design-seats/sc-blocks.css` |
| Primitives | **19/19** in HTML + Blade + React + Flutter | `resources/design-seats/contract.json`, census below |
| Blocks | **6/6** × 3 web seats + Flutter 6/6 | kpi-row, table-toolbar, form-section, empty-state, alert-banner, settings-panel |
| Templates | **3/3** × 3 web seats + Flutter 3/3 | dashboard, list, settings |
| Shell layouts | **7/7** CSS + Flutter | sidebar, topbar, horizontal, compact-sidebar, two-column-sidebar, dual-header, dark-sidebar |
| Flutter seat | primitives 19/19, blocks 6/6, templates 3/3, shells 7/7 (Round 2 WS5 + Round 3 Item 4) | `resources/design-seats/flutter/` (`sc_design` package, goldens light/dark/RTL @390 + shells wide) |

Primitives (19): button, link, input, textarea, select, checkbox, radio,
switch, field, badge, alert, card, dialog, tabs, table, toast, tooltip,
skeleton, spinner. Verify: `node tools/design-seat-census.mjs` → 14/14
seat-kind checks (19+6+3 per web seat + Flutter 19/6/3/7 + CSS shells 7/7).

## Token law

- One vocabulary: `tokens.json` → `php tools/generate-tokens.php` →
  `tokens.generated.css` (`:root` light, `.dark` dark). Never hand-edit
  generated CSS. Dark mode = `.dark` class on `<html>`; `data-theme` is
  the accent-preset dimension, never the mode.
- `--sc-*` variables derive from the same `--background/--primary/--radius`
  roles the utility adapter consumes: one token set, two renderings,
  theme switch = variable swap, zero markup change.
- Standalone (single-file HTML seat, no token sheet): every `var()` carries
  a house fallback hex. Those fallbacks are a theme and are gated as one
  (below) — a fallback-only contrast failure is a real failure.
- Role tokens only in markup (`--sc-text`, `--sc-surface`, …); no palette
  utilities, no arbitrary hex in components. Status text on soft
  backgrounds uses the status role itself, so soft mixes are gated too.
- `--sc-on-danger` exists beside `--sc-danger` (added WS5): dark danger is
  a light red, so fixed white button text failed AA (~2.9:1). Every filled
  surface role ships its `on-*` pair: primary, accent, danger.

## RTL law (automated)

Logical properties only in both sc sheets: `margin/padding/border/inset-
inline-*`, `inline-size/block-size`, `text-align: start`. Physical
`left/right` properties are banned and test-enforced
(`tools/test_check_sc_contrast.py::RtlLogicalLaw`). Directional exceptions
are explicit `[dir="rtl"]` rules only: switch thumb, breadcrumb separator,
pager direction icon. Icons mirror per registry flag, never by guess.
Arabic/Urdu font stack is a token (`font.arabic`); Hijri/Gregorian date
formatting is a project/profile concern, not a CSS one.

## WCAG 2.1 AA gate (automated where feasible)

`python3 tools/check-sc-contrast.py [--json]` — **496/496 pass**
(Round 2 WS5, 13 Dec 2026): the original 88 (32 token role pairs +
8 token soft-badge pairs + 40 sc-fallback text pairs at **≥4.5:1**,
8 non-text pairs at **≥3:1** WCAG 1.4.11) **plus themed presets**:
all **16/16 curated presets** from the theme editor, each applied over
the editor light defaults exactly as `preset()` does, plus the editor
dark defaults — 17 resolved themes × 24 pairs = 408 preset checks.
Exit 1 on any failure; no writes.
`python3 tools/test_check_sc_contrast.py` — 10 tests (maths, denominator,
both modes, preset denominator 16/16, RTL ban, focus/reduced-motion/
forced-colors presence).

Preset fixes the gate forced: editor ok/warn defaults aligned to the
gated house values (`#166534`/`#92400e`, soft-badge 4.39/4.26 → pass);
Ant primary `#1677ff` → `#0958d9` (white-on-primary 4.10 → 6.16);
Material and Mono presets gained `"accent-content":"#ffffff"`
(on-accent 2.68/3.58 → 6.47/4.83). Presets are light-mode themes
(`preset()` assigns over `state.light` only); chart colours and the
editor's randomize() output are not gated.

WS5 fixes the gate caught: light ok/warn soft-badge 4.39/4.26 → fallbacks
darkened (`#166534`, `#92400e`); input boundary 2.21 → `--sc-border-strong`
mix 28%→45% (3.38 light / 4.79 dark); textarea border aligned to
border-strong; dark danger button text via `--sc-on-danger` (6.26).

Also in the sheet, by construction: `:focus-visible` ring on every
interactive primitive, ≥40px targets (`--sc-target: 2.5rem`, checks/
switches/tabs 2.75rem), `prefers-reduced-motion`, `forced-colors`, print
shell suppression, skip link, `aria-invalid`/`aria-current`/`aria-selected`
state styling. Disabled text is exempt from AA contrast (WCAG 1.4.3
incidental) and is not gated.

NOT automated (manual / NOT CHECKED): screen-reader announcements, focus
order in composed pages, 200% zoom reflow, preset chart colours and
randomize() themes, dark variants of presets (none exist yet), touch
target spacing in dense tables, Flutter real-font rendering (goldens use
the Ahem test font), phone visual QA. A preset or soul theme that has
not run the checker may not claim AA.

## Adding a primitive (core-first)

1. Declare it in `contract.json` + gallery oracle first; census must fail
   until HTML, Blade and React all render it (19→20 everywhere or nowhere).
2. Style only with `--sc-*` roles + logical properties; states: default,
   hover, focus-visible, disabled, invalid, loading where applicable.
3. New colour pair → add it to `check-sc-contrast.py` in the same change.
4. Run: census, contrast gate, unit tests, context budget. Visual claim →
   contact sheet (light/dark/RTL, working width + ~390px) or NOT CHECKED.
