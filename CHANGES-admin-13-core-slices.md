# CHANGES — Admin Mode 13 core slices wiring (12 Dec 2026)

Census before: Admin nav hand-written per host; 5 core slices
shown (1 action-wired), Auth/Party no screen, 6 gated off
with dead `/operations/*` nav fallback URLs, core UIs
registered but unlinked duplicates, Users/MFA core pages
500 in hosts without published starter components.

## Added
- `src/Support/AdminContributions.php` — derived registry of
  all 13 core slices: group, label, route, gate (env +
  settings key + Settings section + named reason), scoped
  visibility. State derived per request: `linked`,
  `linked_inactive` (Party), `gated_off` (disabled + reason
  + Settings toggle link, never a dead URL). Host override
  per slice via `laraslice.admin.contributions.{Slice}.url`.
- Settings gate toggles: every gated slice declares an
  `enabled` toggle in its Settings-hub section (ApiTokens,
  Webhooks, Notifications, QueuesJobs, DataImport,
  FileMedia, Party); all 6 gates now read the settings row
  first (Party already did), then config, then env.
  Enabling registers routes on the next request.
- `laraslice.users.web_ui_enabled` (default on): hosts with
  their own principal registry switch the core Users
  directory CRUD + generated export off; MFA/devices/
  security/self-service stay registered.
- ApiTokens migration create-if-missing
  `personal_access_tokens` (hosts without Sanctum's
  published migration 500ed when the gate was enabled).

## Fixed
- `SliceManager::getNavigableSlices()` no longer invents
  dead fallback URLs for slices whose declared navigation
  route is not registered (gated off).
- Roles manifest navigation now declares label/route/icon/
  order/permission (was group-only); Settings navigation
  route points at the hub, not SMTP.
- Starter views fallback location registered, so
  `@include('components.ui.*')` inside core components
  resolves in hosts that never published them (Users
  directory + MFA console 500).
- Roles index "Users List" link resolves through the Users
  contribution (host override aware), not a hard route name.
- `AdminMode::groups()/isSystemSlice()` file core slices by
  declared contribution, needle map only as host fallback.

## Tests
- `tests/Unit/AdminContributionsTest.php` (registry census
  vs `src/Slices` dirs, grouping).
- Host app (Certifusion port): derived Admin nav, duplicate
  screens redirect to core surfaces, gated toggle cycle
  live-verified for all 6 slices (404 → enable in Settings
  → 200 → off → 404).

NOT pushed — release gate (demo + this file + owner approval).
