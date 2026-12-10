# Quarantined BlatUI components

**Status: quarantined, NOT deleted — 9 Dec 2026 (Design System programme, Step 2).**

These 281 components were moved out of
`resources/stubs/starter/views/components/ui/` (the published,
`slice:install`-emitted set) because they are not reachable from any
slice view, starter layout/block, or PHP generator, and are not needed
by the media conformance pilot or the form contract. The blessed set
(111 components) is derived, not guessed — see
`conformance/ui/blessed-components.json` for the derivation.

Quarantined components:

- are **not** published by `slice:install` and never emitted by
  `slice:make`;
- remain in-repo for archaeology and possible re-blessing (propose via
  `conformance/ui/proposals.json`; the standard owner decides);
- are not maintained: no token, state-matrix or a11y guarantees.

## ADR — `server-table` and `server-tree-table`: DROPPED

`server-table` was Livewire-driven (`wire:click` sorting, `wire:model`
selection) inside a stack whose contract is Blade+Alpine. Decision
(Claude-reviewed programme, D3): **drop the component** rather than
rewrite it. Slices render tables directly against the `data-table`
contract (declared column widths, typed cells), which already exists
and is what the shipped slices actually use — `server-table` had zero
usage in slices or starter layouts. If a future server-driven table is
needed, it will be designed against the contract as a new blessed
component, not resurrected from quarantine.
