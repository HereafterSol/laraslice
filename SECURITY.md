# Security policy

## Reporting a vulnerability

Please report security issues privately to **[SECURITY CONTACT PLACEHOLDER]**. Include the affected release, a concise impact description, and safe reproduction steps. Do not include production credentials or personal data. The placeholder must be replaced with a monitored private disclosure channel before release.

## Adapter and generator sandbox contract

Adapters and generators that process project declarations must be run by the host application in an isolated worker with:

- network access disabled;
- a read-only package/runtime root;
- write access limited to the target project directory;
- a scrubbed environment containing only explicitly required variables;
- CPU, memory, process-count, and wall-clock limits.

Since the Phase 1 fix pass, the package ships a basic runner — `LaraSlice\Target\AdapterSandbox` — implementing argv-only execution (no shell), environment scrubbing to an explicit allowlist, working-directory confinement, wall-clock timeout, output caps, and network isolation via `unshare -n` where available. It does NOT yet enforce CPU/memory/process-count limits or a read-only runtime root, and it is process-level isolation (same OS user), not a hostile-code boundary: callers running untrusted adapters still need container/VM isolation at deployment. In-process generator calls remain trusted code and do not satisfy this contract by themselves.


## Crypto-agility

Algorithms are declared in config (`hashing.driver`, `app.cipher`, `laraslice.auth.crypto.*`), never hard-coded, so migration — including to NIST post-quantum suites — is a config change with evidence. `CryptoAgility::findings()` reports undeclared posture (PQC successors, harvest-sensitive classes, key rotation, PQC-ready TLS) as named findings. See SliceContract §7.17 (experimental profile).
