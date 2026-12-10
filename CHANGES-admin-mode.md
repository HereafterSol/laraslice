# CHANGES — Admin Mode / Business Mode (10 Dec 2026, owner directive)

Framework/core slices and system settings behind ONE mode switch
at the top of the sidebar; business sidebar and system sidebar
never mix. Same contract every seat (skill §30).

## Added
- `src/Support/AdminMode.php` — mode resolution (session),
  permission gating (super-admin/super-dev full; declared
  `admin.mode` permission = scoped tenant admin, People &
  Access only; staff no switch), grouped system sidebar
  builder (People & Access · System · Data), system-slice
  detection.
- `src/Http/Controllers/AdminModeController.php` + route
  `POST /laraslice/admin-mode` (`laraslice.admin_mode`) —
  sets session mode; entering Admin mode writes audit entry
  `admin.mode_entered`; logout resets via session invalidation.
- `resources/stubs/starter/views/layouts/partials/admin-mode-switch.blade.php`
  — segmented Business|Admin control, ADMIN MODE badge,
  Return to Business, "System settings · core slices"
  breadcrumb line. Project tokens only.
- `tests/Unit/AdminModeTest.php` — 3 tests.

## Changed
- `src/Support/NavStructure.php` — Admin mode returns the
  grouped system sidebar only; business mode excludes
  core/system slices (no Administration group behind the
  switch); return gains `mode` + `canAdminMode`.
- Starter layout includes the switch partial in the sidebar
  header. Demo app layout mirrors both (its nav is built
  inline) — demo is symlinked to this framework tree.

## Gaps / NOT CHECKED
- Audit log, Backup, Danger zone have no dedicated nav
  screens yet in the demo fleet; Admin groups link the
  existing core surfaces (Users, Roles, Workflows, Settings,
  API Tokens, Webhooks, Notifications, Queues, Data Import,
  Media, Parties). Audit entries are written
  (`admin.mode_entered`) but no Audit nav screen is linked.
- Scoped tenant-admin path (`admin.mode` permission) is
  unit-covered for grouping, not browser-verified with a
  real tenant-admin user.
- Mobile tab-bar mode behaviour (HTML seat pattern) not yet
  in the LaraSlice shell.

NOT pushed — release gate (demo + this file + owner approval).

## Nav dedupe (10 Dec 2026)
Duplicate nav entries (same label + URL leaf, e.g. Firewall Logs
carried twice under different prefixes) are deduped in
NavStructure::dedupeSlices, applied to sidebar build and command
palette. Unit test: AdminModeTest::test_nav_dedupes_duplicate_slices.
