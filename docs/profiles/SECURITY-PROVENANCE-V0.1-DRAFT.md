# SliceContract Security + Provenance Profile (v0.1 DRAFT)

> **Status: DRAFT (0.1.0-draft).** Separate SliceContract profile per **Decision D17**. Not graduated.

## 1. Boundary vs Studio Security Baseline (D17)

- **Studio Security Baseline** (`SecurityPolicyService`, MFA mandates, host HTTP security headers, session idle timeouts, rate limits) stays **outside** SliceContract as host/framework runtime policy.
- **Security + Provenance Profile (`security-provenance` v0.1 DRAFT)** sits **inside** SliceContract as a portable declaration & supply-chain attestation contract for declarations, slice bundles, builds, and tamper-evident audit chains.

## 2. SLSA Provenance Targets

| Artifact Class | Target Level | Current Proof / Path |
|---|---|---|
| **Generated Applications** | **SLSA Build L2** | Hosted/CI build service generates deterministic manifest + artefact hashes, signed provenance envelope attached in CI build output |
| **Studio & Runtime Adapters** | **SLSA Build L3 (path)** | Ephemeral isolated CI builders, non-falsifiable builder identity, signed provenance envelopes verified prior to adapter/Studio release |

## 3. Declaration & Bundle Signing

Every signed declaration bundle / backup snapshot records:
- Canonical SHA-256 subject digest (`subject.digest_sha256`) computed over normalized JSON/YAML entries sorted lexicographically.
- Signature block with `key_id`, `algorithm`, `signature`, and ISO-8601 `signed_at`.
- Key-revocation metadata (`revocation.revoked_key_ids`) checked prior to trusting any bundle.

## 4. Signing-Key-Loss Recovery Path

If an environment loses an active signing key (`key_id` rotated or destroyed):
1. Restore MUST still verify **structural integrity & content SHA-256 digests** plus the **local audit hash-chain (`AuditChain::verify()`)**.
2. Signature verification transitions cleanly to a structured **unverified-key / degraded trust state** (`signature_status: key_missing`, exit status distinguishable from tampered content vs revoked key).
3. Tampered payload hashes or broken audit hash-chain links ALWAYS fail closed even during key-loss recovery.
4. Once an operator provisions a new key and completes an audited re-sign event (`laraslice.backup.resigned` / `studio:restore`), provenance resumes cleanly from the recovery anchor.

## 5. Multi-Node Audit Hash-Chain Discipline (D19)

All local entries appended to `laraslice_audit_logs` form a hash chain (`prev_hash` -> `entry_hash`). Under multi-node deployment:
- Concurrent nodes MUST serialize `lastLocalHash()` + `insert()` via distributed cache lock (`Cache::lock`) AND database transaction / row locking (`lockForUpdate()` where driver supports it) so parallel writers NEVER fork `prev_hash`.
- Append failures fail closed (`AuditWriteException`) unless explicitly degraded by configuration.
