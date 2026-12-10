# Vercel Web Interface Guidelines — PINNED SNAPSHOT (review checklist)

> **Source:** vercel-labs/web-interface-guidelines (MIT)
> **Pinned commit:** 434b7f91364665f2f733b310ec54809bf8f37937
> **Snapshot taken:** 2026-12-09 (one-time fetch, chair-verified)
> **Rule:** this snapshot is the ONLY copy used at review time.
> Reviews NEVER fetch the live upstream at review time, and the
> upstream agent-skill integration (which re-fetches rules before
> every audit) is **not adopted** — unpinned live fetch is a
> supply-chain anti-pattern for this programme. To update: a human
> re-pins a new commit SHA here, with the diff reviewed.

Condensed checklist (paraphrased; grouped as upstream):

## Interactions
- [ ] Full keyboard operability per WAI-ARIA APG; visible,
      unobscured focus ring (`:focus-visible`, `:focus-within` for
      groups); sticky chrome never covers the focused element.
- [ ] Focus is managed: traps in overlays, focus moved in and
      returned on close.
- [ ] Hit targets ≥ 24px (mobile ≥ 44px); visual targets smaller
      than that get expanded hit areas.
- [ ] Mobile inputs ≥ 16px font (prevents iOS focus zoom); browser
      zoom never disabled; `touch-action: manipulation`.
- [ ] Paste never blocked; loading buttons keep their label and
      show a spinner; spinners have show-delay + minimum duration.
- [ ] State lives in the URL: filters, tabs, pagination, expanded
      panels are deep-linkable; back/forward restores scroll.
- [ ] Destructive actions confirmed or undoable; optimistic
      updates reconcile or roll back on failure.
- [ ] Async updates announced politely (aria-live); links are real
      links (`<a>`), never buttons/divs for navigation.
- [ ] Gestures always have tap/click + keyboard alternatives.

## Animation
- [ ] `prefers-reduced-motion` honoured with a real variant.
- [ ] Prefer CSS > Web Animations API > JS libraries.
- [ ] Animate compositor properties only (transform, opacity);
      never `transition: all`; motion anchored to its physical
      origin (transform-origin); animations interruptible.

## Layout
- [ ] Deliberate alignment (grid/baseline/edge); optical ±1px
      adjustments where perception wins.
- [ ] Checked on mobile, laptop, ultra-wide; safe areas respected;
      no accidental scrollbars; intrinsic layout over JS measuring.

## Content
- [ ] Inline help before tooltips; skeletons mirror final layout
      (no CLS); page titles reflect context; no dead ends.
- [ ] All states designed: empty, sparse, dense, error.
- [ ] Tabular numbers for comparisons; status never colour-alone;
      icons labelled; semantics before ARIA; heading hierarchy +
      skip link; locale-aware dates/numbers; `translate="no"` on
      brand/code tokens.

## Forms
- [ ] Enter submits; textarea submits on Cmd/Ctrl+Enter; every
      control labelled; label click focuses the control.
- [ ] Submit stays enabled until in-flight; don't pre-disable to
      hide validation; don't block typing — validate instead.
- [ ] Errors next to fields; first error focused on submit.
- [ ] `autocomplete`, meaningful `name`, correct `type`/`inputmode`;
      spellcheck off for emails/codes/usernames; placeholders are
      examples ending with `…`; unsaved-changes warning; paste of
      one-time codes allowed.

## Performance
- [ ] Test throttled (CPU/network) and on low-power modes; batch
      layout reads/writes; virtualise long lists; preload only
      above-the-fold media; explicit image dimensions (no CLS);
      preconnect asset origins; subset fonts; heavy work off the
      main thread; video instead of animated GIFs.

## Design
- [ ] Layered shadows (ambient + direct); semi-transparent
      borders; nested radii concentric (child ≤ parent); hue-tinted
      borders/shadows on coloured surfaces; colour-blind-safe chart
      palettes; interactive states have MORE contrast than rest;
      `theme-color` and `color-scheme` set correctly.

*Vercel-specific copywriting preferences in the upstream repo are
brand choices, not universal rules; they are intentionally NOT
adopted here except: active voice, specific action labels on
buttons, and error messages that tell the user how to fix the
problem.*
