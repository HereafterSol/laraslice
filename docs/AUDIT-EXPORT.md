# Studio audit log — SIEM export & off-box forwarding

The Studio keeps an append-only, hash-chained action log at
`storage/app/laraslice/studio-actions.jsonl` (actor, action, target,
before/after manifest hashes). Every entry carries `prev_hash` (the
SHA-256 of the previous raw line; `GENESIS` for the first) and
`hash` (SHA-256 over `prev_hash` + the canonical entry core), so
editing, reordering or deleting any line breaks verification of
every later entry.

## Export

```bash
php artisan slice:audit-export                 # JSON lines to stdout
php artisan slice:audit-export --output=/var/log/laraslice/studio-audit.jsonl
```

Each line is an ECS-flavoured event: `@timestamp`, `event.dataset`
(`laraslice.studio`), `event.action`, `actor.id`, `target`,
`hashes.before/after`, and the `chain` hashes so the receiving
system can re-verify independently. The chain is verified before
export; a broken chain exits with code 2 and refuses to export
unless `--allow-broken` is passed. The summary line goes to stderr
so stdout stays pure JSONL.

## Off-box pattern (recommended)

The log only protects history while it stays append-only **and**
is copied somewhere the Studio host cannot rewrite:

1. Run `slice:audit-export --output=...` on a schedule (cron/systemd
   timer) into a directory the web user can append to but not
   rewrite, **or** tail the source `.jsonl` directly.
2. Ship it off-box with your normal forwarder (Filebeat, Fluent
   Bit, Vector, rsyslog `omfwd`) to the SIEM/log platform. The
   events are plain JSON lines; no custom parser is needed.
3. Alert on two signals: an export run exiting 2 (chain broken),
   and a gap in `@timestamp` continuity during operating hours
   (possible log truncation on the host).

Verification on the receiving side: recompute `hash` per event
from `chain.prev` + the event core fields (`at`, `actor.id`,
`event.action`, `target`, `hashes.before`, `hashes.after`) and
check each event's `chain.prev` equals the SHA-256 of the
previous raw source line.
