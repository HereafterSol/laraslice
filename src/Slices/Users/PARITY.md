# Users Slice — Declaration Parity Inventory (G1)

**Gate G1 of the Party-slice panel (9 Dec 2026):** the shipped Users
slice is materially richer than its SliceContract declaration. Before
any new identity slice composes on top of it, every shipped table is
classified here, and a test keeps the classification honest.

**Declaration (standard):** `slices/users` declares exactly two models
— `principal` and `user_profile` — and states: *"Credentials are never
stored here (the Auth slice owns them)."* The Auth declaration owns
`credential`, `session` and `api_token`.

**Shipped reality:** 15 tables, 15 models. Only 2 are Users-owned; 12
are Auth-owned artefacts stored inside this slice's migrations (the
shipped slice predates the declaration split and was never reconciled);
1 is an application extension.

| Table | Model | Owner | Declaration model |
|---|---|---|---|
| `users` | `User` | **Users** | `principal` |
| `user_details` | `UserDetail` | **Users** | `user_profile` |
| `user_creds` | `UserCred` | Auth (stored here) | `credential` |
| `user_passkeys` | `UserPasskey` | Auth (stored here) | `credential` (passkey) |
| `user_factors` | `UserFactor` | Auth (stored here) | `credential` (MFA factor) |
| `user_codes` | `UserCode` | Auth (stored here) | `credential` (one-time code) |
| `user_recovery_codes` | `UserRecoveryCode` | Auth (stored here) | `credential` (recovery) |
| `user_resets` | `UserReset` | Auth (stored here) | `credential` (reset) |
| `user_tokens` | `UserToken` | Auth (stored here) | `api_token` |
| `user_attempts` | `UserAttempt` | Auth (stored here) | credential lockout machinery |
| `user_connect` | `UserConnect` | Auth (stored here) | credential (federated link) |
| `user_devices` | `UserDevice` | Auth (stored here) | `session` device/trust |
| `user_checks` | `UserCheck` | Auth (stored here) | credential (verification challenge) |
| `user_push_devices` | `UserPushDevice` | Auth (stored here) | `session` (MFA-approval push target) |
| `user_security_logs` | `UserSecurityLog` | Application extension | — (canonical trail: Audit slice) |

**Drift found and fixed in this reconciliation (9 Dec 2026):** the
manifest `child_tables` (slice.json + slice.yaml) listed only 11 child
tables; `user_passkeys`, `user_recovery_codes` and `user_security_logs`
existed in migrations but not in the manifest. Both manifests now list
all 14 child tables (root `users` is the slice root, not a child).

**Machine-readable form:** `parity.json` (same folder). **Enforcement:**
`tests/Unit/Slices/UsersDeclarationParityTest.php` compares migrations
↔ models ↔ manifest `child_tables` ↔ `parity.json` and fails on any
drift in either direction. Ownership here is a *classification*, not a
relocation: the Auth-owned tables stay physically in this slice (moving
them is a separate, owner-gated migration); what G1 removes is the
*unrecorded* drift.
