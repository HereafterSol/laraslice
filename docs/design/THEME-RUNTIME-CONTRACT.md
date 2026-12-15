# Theme Runtime Contract (Design System Step 3)

One table — `LaraSlice\Support\ThemeRuntime::DIMENSIONS` — drives
every surface that touches the theme. Nothing hand-copies
dimension logic; `ThemeRuntimeContractTest` fails on drift
between the table, the CSS selectors, the Alpine store and the
heads.

## Dimensions

| Dimension | Attribute | Default | Omit (= no attribute) |
|---|---|---|---|
| base | `data-base` | neutral | neutral |
| preset | `data-theme` | default | default |
| radius | `data-radius` | 0.25 | — (always emitted) |
| font | `data-font` | sans | sans |
| fontHeading | `data-font-heading` | sans | sans |
| shadow | `data-shadow` | default | default |
| spacing | `data-spacing` | default | default |
| tracking | `data-tracking` | normal | normal |
| inputStyle | `data-input-style` | fill | outline |
| soul | `data-soul` | enterprise | default |
| mode (personal) | `.dark` class + `data-mode` + `color-scheme` | light | — |

Allowed values per dimension live in the contract table only.
`data-theme` is the accent preset — dark mode is **never**
`data-theme="dark"` (that overload silently breaks presets;
the sc-* sheet previously did this and was fixed in Step 4).

## Resolution & fallback

Per brand dimension: **server-saved (Settings → Theme) >
localStorage (`theme:<dimension>`) > contract default**.
A value outside the allow-list at any layer is ignored and
resolution falls through — never a dead attribute on `<html>`.
Enforced at every layer: save endpoint (422), `savedTheme()`
(drops stale values), restorer, Alpine store (`set()` rejects,
storage events validate).

`mode` is personal, never server-saved: `light` (default —
an untouched install never auto-flips dark on a dark OS),
`dark`, or `system` (follows `prefers-color-scheme`, live).
Invalid mode → `light`. Apps registering
`registerBlatUI(Alpine, {darkMode: 'system'|'class'|false})`
change only the no-stored-choice fallback / disable dark;
the restorer's first paint uses the stored mode, so a
`system`-policy app with no stored choice may paint light
once — declare the policy server-side if that matters.

## No-flash invariant

The pre-paint restorer is generated from the contract
(`ThemeRuntime::restorerScript()`) and emitted in `<head>`
before stylesheets paint, on **every** document shell:
starter app head, Studio layout, auth sign-in head.
It emits the full resolved attribute set — including defaults
that differ from the CSS `:root` look (`soul=enterprise`,
`inputStyle=fill`, `data-radius`) — so Alpine booting later
changes nothing visually. (Before Step 3 the hand-copied
restorers missed shadow/spacing/tracking/fontHeading and
disagreed with the store on radius/soul/inputStyle: a visible
post-boot flip on every fresh install.)

Restorer guarantees: synchronous, dependency-free,
exception-proof (blocked localStorage / missing matchMedia
land on server/defaults), sets `color-scheme` so scrollbars
and form controls match first paint.

## Fixtures & verification

- `conformance/ui/theme-runtime-fixtures.json` — switching,
  dark/system, server-beats-local, invalid-fallback and
  untouched-default cases.
- `node tools/check-theme-runtime.mjs` — executes the actual
  generated restorer JS against every fixture.
- `ThemeRuntimeContractTest` — PHP mirror `resolve()` against
  the same fixtures + table↔CSS↔store↔heads drift gates.

## Changing the contract

Add a value: contract table → CSS selector in `blatui.css` →
store table in `blatui-core.js` → fixture. The test names
whichever leg is missing. Change a default: contract + store
+ fixtures, and check the effective look of an untouched
install does not silently change (radius 0.625→0.25 in Step 3
was look-preserving because soul=enterprise already forced
0.25).

## Fixed-dark shells & dark-mode policy (agy review, Step 3)

Sign-in, lockscreen and the legacy Studio layout are
fixed-dark surfaces: brand dimensions apply, mode is pinned
dark (`fixedDark: true`) so `color-scheme` matches their
chrome and no light flash occurs. Print/public record
documents are standalone and exempt (named in the test).

Dark-mode policy is server-declared:
`config('laraslice.theme_dark_mode')` = `class` (default) |
`system` | `false` (light-only, enforced pre-paint).
`registerBlatUI(Alpine, {darkMode})` must match it.
CSP: `ThemeRuntime::restorerScriptTag($theme, $nonce)` —
pass `Vite::cspNonce()` under a nonce policy.
Contract version: `ThemeRuntime::CONTRACT_VERSION`.

Font presets name families; loading them is the host app's
job (self-hosted @font-face recommended — no CDN commitment).
An unloaded family falls back to the stack, never breaks.
