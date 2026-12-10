# SLSA Provenance Targets & Release Assurance

**Profile:** Security + Provenance v0.1 DRAFT (`schemas/security-provenance-v0.1.json`, `docs/profiles/SECURITY-PROVENANCE-V0.1-DRAFT.md`)  
**Binding Decisions:** D15 (Studio never promotes), D17 (Security+Provenance stays separate from Studio Security Baseline)

## 1. SLSA Build Level Targets

| Artifact / Repository | Required SLSA Target | Attestation & Signing Posture |
| --- | --- | --- |
| Generated / Host LaraSlice Application Repos (`app/Slices/*`, release tarballs/images) | **SLSA Build L2** | Hosted CI runner builds artifact + emits non-forgeable provenance (`slsa_level: L2`, builder identity, commit SHA, build invocation ID, dependency digest lock). |
| LaraSlice Studio Core Package & Official Adapters (CLI, MCP server, Provider adapters) | **SLSA Build L3** | Isolated, hermetic CI build environment + hardware-backed or OIDC/Sigstore ephemeral key signing (`slsa_level: L3`, isolated builder environment, verified provenance predicate + SHA-256 subject digest). |

## 2. Signing Key Loss Recovery & Tamper Verification Path

Implemented in `LaraSlice\Core\Governance\RestoreDrillService`:

1. **Snapshot Export (`slice:restore-drill --export=...`):**
   - Exports `policy/studio-policy.yaml`, `porting/system.yaml`, Blueprint drafts, plan approvals, and the local `laraslice_audit_logs` hash chain into a deterministic canonical bundle (`laraslice/studio-state-bundle/v1`).
   - Computes `subject.digest_sha256` over the canonicalized payload and optionally attaches a detached cryptographic signature block.
2. **Clean-Environment Restore & Tamper Defense (`slice:restore-drill --restore=...`):**
   - Always validates `subject.digest_sha256` against freshly canonicalized payload JSON BEFORE writing any state (fail-closed on any payload modification).
   - Verifies bundle signature against trusted keys and checks `conformance/governance/revoked.json`.
   - Replays audit entries into the clean DB and executes `AuditChain::verify()` end-to-end — any broken `prev_hash` / `entry_hash` link fails the restore closed.
3. **Documented Key-Loss Recovery Path (`--allow-key-loss` / `allow_key_loss_recovery: true`):**
   - If the original signing key is lost/rotated cleanly (`signature_status = key_missing`), restores fail unless key-loss recovery is explicitly authorized AND payload digest + `AuditChain::verify()` BOTH pass.
   - Restored state is explicitly marked `degraded_trust = true` and requires human SecAdmin re-signing under the new active key before downstream CI pipelines accept it.
   - **Invariant:** A *revoked* key (`signature_status = revoked`) or a *mismatched* signature (`signature_status = signature_mismatch`) or a *tampered payload* NEVER succeeds even when key-loss recovery is enabled.
