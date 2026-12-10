# Multi-Node Deployment & Scaling Profile (D19)

This profile specifies how a generated LaraSlice application runs safely across **2+ stateless application nodes** behind a load balancer, plus the database-backed multi-server jobs/outbox discipline.

## 1. Reference Topology (Stateless N-Node Architecture)

| Component | Multi-Node Configuration | Why Required |
|---|---|---|
| **Load Balancer** | Stateless round-robin / least-conn TLS termination, health check `/up` or `/queues/health` | Zero node affinity required once session & cache move off local disk |
| **App Nodes (2..N)** | Identical PHP 8.2+ FPM/Octane containers (`php artisan slice:cache` baked in image) | No mutable slice YAML or session files stored on node-local disk |
| **Sessions & Cache** | Redis (`SESSION_DRIVER=redis`, `CACHE_STORE=redis`) | Prevents split sessions, CSRF failures, and stale per-node `MetadataProjector` / `SliceManager` caches |
| **Database** | Shared primary PostgreSQL / MySQL 8+ (SQLite reserved for single-node dev/test only) | Serializable ACID transactions + row-level locks (`FOR UPDATE`) for jobs, outbox, and audit chaining |
| **FileMedia Storage** | Shared S3-compatible object storage (`LARASLICE_MEDIA_DISK=s3`, `FILESYSTEM_DISK=s3`) — non-public disk | Uploaded media, generated variants, and downloads resolve identically regardless of which node handles upload vs download |
| **Queue Workers** | Multiple stateless worker processes using DB leases (`QueueWorkerCoordinator` + heartbeats + graceful drain) | Safe concurrent processing with zero broker dependency (app DB only) |
| **Scheduler** | **Single active scheduler** (`onOneServer()` backed by shared Redis/cache lock, or dedicated scheduler container) | Prevents duplicate cron/digest/outbox sweep execution |

---

## 2. Multi-Node Audit Hash-Chain Discipline

`LaraSlice\Core\Audit\AuditLogger::record()` serializes local hash-chain appends (`prev_hash` -> `entry_hash`) using:
1. A distributed lock (`Cache::lock('laraslice:audit:chain:lock', 10)->block(5)`) backed by Redis/shared cache in production.
2. A database transaction wrapping `AuditChain::lastLocalHash()` (with `lockForUpdate()` where driver/table supports it) and the `DB::table('laraslice_audit_logs')->insert(...)` call.

Result: two nodes logging concurrently never read the same `prev_hash` or fork the chain.

---

## 3. Multi-Server Jobs & Transactional Outbox Posture (No Broker, App DB Only)

Built directly into `src/Slices/QueuesJobs/`:
- **Transactional Outbox (`laraslice_job_outbox`):** Domain state mutations write outbox events inside the SAME DB transaction as the business write, carrying an optional `idempotency_key` (`unique`) to prevent duplicate enqueue on retry.
- **Worker Leases (`laraslice_job_leases`):** Multiple worker nodes atomically claim due jobs (`lease_owner`, `lease_token`, `lease_expires_at`, `heartbeat_at`). Expired leases are reclaimable cleanly after worker crash.
- **Heartbeats & Graceful Drain:** Long-running workers renew `heartbeat_at`/`lease_expires_at` via `renewHeartbeat()`; setting drain mode (`requestDrain()`) halts new lease acquisition while finishing in-flight work cleanly.

---

## 4. FileMedia Shared Disk Readiness

`MediaService` reads `config('laraslice.media.disk', 'local')` via `Storage::disk(...)`, stores path-relative object keys (`media/YYYY/MM/...`), never assumes `public_path()` or local OS paths for `s3`/`gcs` disks, computes SHA-256 checksums via temporary stream/content, and serves downloads through `Storage::disk($disk)->readStream(...)` or driver download URL behind authorization checks.
