# C10 Design Token & Accessibility Enforcement Pass

**Status:** Enforced in CI error mode (`Phase2UiA11yGatesTest` + `UiConformanceTest` + `StudioAccessibleButtonsTest`)

## 1. Dialog & Modal Focus Management

All BlatUI modal primitives (`dialog-content`, `sheet-content`, `alert-dialog-content`, `drawer-content`, `command-dialog`) and Dev Studio modal overlays (`wizard-modals`, `design-panel`, `schema-panel`, `porting-modal`) implement:

- **ARIA semantics:** `role="dialog"` (or `role="alertdialog"` for destructive confirmation) and `aria-modal="true"` with `aria-labelledby`/`aria-describedby` (`x-blat-labelledby` or explicit labels).
- **Focus trap & scroll lock:** `x-trap.noscroll.inert` keeps `Tab` and `Shift+Tab` cycling inside the open modal while making background DOM inert.
- **Deterministic initial focus & restoration:** `blatDialogFocusDirective` (`x-blat-dialog-focus` in `resources/stubs/starter/js/blatui-core.js`) captures `document.activeElement` right before opening, shifts focus to `[autofocus]` / first focusable control / container on open, and restores focus to the connected trigger element on close.
- **Keyboard dismissal:** `@keydown.escape.window` closes dismissible dialogs and drawers without trapping keyboard navigation.

## 2. Keyboard & Accessible-Name Audit Matrix

| Surface / Route Scope | Keyboard Journey | Automated Verification | Notes |
| --- | --- | --- | --- |
| Studio Shell (`studio-shell`) | Top mode tabs (`Plan`, `Design`, `Build/Create`, `Manage`, `Operate`), overflow menu, `⌘\` / button host sidebar toggle | Verified (`Phase2StudioSplitAndScaleTest`, `Phase2UiA11yGatesTest`) | Host sidebar collapses via `laraslice-toggle-host-sidebar` at desktop widths (`1280px–1440px`) |
| Plan Panel (`plan-panel`) | Tab through ID-backed Actor, Role, Journey (`actor_id` `<select>`), Metric, Operation inputs + collapsible Raw DSL `<details>` | Verified (`Phase2PlanAndDriftTest`, `Phase2UiA11yGatesTest`) | Every icon-only delete/step button carries `aria-label` and `>= 24px` target |
| Design Panel (`design-panel`) | Collapsible Explorer/Inspector `<aside>` buttons, YAML Import / DB Introspect / New Slice dialogs, quick-filter reorder arrows | Verified (`Phase2StudioSplitAndScaleTest`, `Phase2UiA11yGatesTest`) | Quick-filter reorder buttons resized from `20px` (`size-5`) to `24px` (`size-6`) |
| Create & Manage Panels (`create-panel`, `manage-panel`, `wizard-modals`) | Slice search input, domain filter dropdown, virtualized/windowed list rows, danger menu, Delete/Diff dialogs | Verified (`Phase2StudioSplitAndScaleTest`, `Phase2UiA11yGatesTest`) | Toast & progress indicators carry `role="status"` + `aria-live="polite"` |
| Schema, AI Settings, Settings Hub, Dashboard, Checklist | Settings search, AI provider radio cards & tab buttons, modal close buttons | Verified (`Phase2UiA11yGatesTest`) | Direct `<x-lucide-*>` icons migrated to semantic `<x-ui.icon>` on audited Studio views |
| BlatUI Starter Components (`dialog`, `sheet`, `drawer`, `row-actions`, `data-table`, `combobox-relationship`, `repeater`, `ai-copilot-bubble`) | Row kebab menu (`aria-haspopup`, `aria-expanded`, `Escape`), search clear buttons, row removal triggers | Verified (`UiConformanceTest`, `Phase2UiA11yGatesTest`) | Physical utilities converted to RTL-safe logical properties (`ms-`/`me-`/`ps-`/`pe-`/`start-`/`end-`/`text-start`/`text-end`) |

## 3. CI Error-Mode Gates

`tests/Architecture/Phase2UiA11yGatesTest.php` runs in CI error mode (hard failure, non-waivable for regressions) across Studio views and Starter UI primitives:

1. **Zero empty-accessible-name `<button>` controls:** Fails if any `<button>` renders only `<svg>`, `<x-ui.icon>`, `<x-lucide-*>`, or whitespace without text, `aria-label`, `sr-only`, `x-text`, or dynamic label expression.
2. **Minimum 24px touch target floor:** Fails if any `<button>` uses sub-24px size utilities (`size-1`..`size-5`, `h-1`..`h-5`, `w-1`..`w-5`) without at least `24px` (`size-6`/`min-h-6 min-w-6`).
3. **Logical CSS directionality:** Fails on physical Tailwind directional classes (`ml-`, `mr-`, `pl-`, `pr-`, `text-left`, `text-right`, `left-`, `right-`) in audited Studio views and content components (excluding intentional viewport-edge positioning primitives and printable documents).
4. **Modal focus & ARIA completeness:** Verifies BlatUI modal components and Studio overlays carry `role="dialog"`/`role="alertdialog"`, `aria-modal="true"`, `x-trap.noscroll.inert`, and `x-blat-dialog-focus`.
5. **Token & semantic icon seam:** Verifies audited primary Studio screens (`plan-panel`, `operate-panel`, `ai-settings`, `settings-hub`, `checklist`, `dashboard`, `schema-panel`) avoid direct `<x-lucide-*>` and hardcoded `bg-slate-950` blocks.

## 4. Environment Boundary / What Was Not Checked Live

- Live interactive desktop screen-reader audio pass (NVDA / VoiceOver / JAWS) and live browser focus-ring visual inspection were **not** executed in this headless CLI environment; compliance is enforced programmatically at source/template/DOM-attribute and Blade-compilation levels.
