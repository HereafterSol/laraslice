# Release upgrade checklist template

Copy this file into the release notes for every release and replace each placeholder. A release is not ready while any action-required item is left ambiguous.

## Release {{ version }}

- [ ] **Breaking changes:** {{ none, or describe the required migration }}
- [ ] **Security changes:** {{ none, or describe operator action }}
- [ ] **Configuration changes:** {{ none, or list new/changed keys and defaults }}
- [ ] **Database changes:** {{ none, or migration and rollback guidance }}
- [ ] **Required actions:** {{ commands, downtime, or follow-up steps }}
- [ ] **Verification:** {{ checks operators should run after upgrading }}
- [ ] **Rollback:** {{ safe rollback procedure and limits }}

## Pending release-note items (fold into the next release, then clear)

- **Blueprint dialect bridge (no operator action):** persisted
  manifest-dialect `slice.yaml` files that `slice:blueprint:validate`
  and Studio Design previously rejected now validate — generator-owned
  `active`/`namespace`, runtime-read `access.own_scope`, empty
  `options: {}` serialized onto non-enum fields, `type: select`
  fields, `ui.directory.report`/`reports`/`create_label`, and form
  sections identified by `handle` (canonicalised to `key`). Existing
  installs heal on upgrade; no declaration migration is required and
  no key is stripped, so own-scope narrowing and report declarations
  survive a Design apply. Genuinely invalid blueprints still reject
  (unknown keys, non-empty options on non-enum fields, malformed
  access/report shapes). Verification after upgrading:
  `php artisan slice:blueprint:validate <path-to-slice.yaml>` on any
  previously-rejected slice.
