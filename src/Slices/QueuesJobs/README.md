# Queues/Jobs (QJ) — governance slice

SliceContract declaration: `queuesjobs` 0.1.0 (Experimental).
Governance over the queue runtime's **own** tables — this slice
creates no parallel queue store and no tables of its own.

## Queue driver: database (default)

The documented default queue driver is Laravel's **database**
driver. No Redis, no broker, no external infrastructure is
required anywhere in this slice.

In the host app (`config/queue.php` / `.env`):

```
QUEUE_CONNECTION=database
```

The host must carry Laravel's queue tables (`jobs`,
`failed_jobs`, `job_batches`) — created by the framework's own
migrations (`php artisan queue:table` on older skeletons, or
the default Laravel migrations).

Run a worker for the governed queues:

```
php artisan queue:work --queue=notifications,webhooks,reports,default
```

Add `--tries`, `--timeout` etc. only as operational overrides;
per-job policy comes from the registry (below), not from the
worker command line.

## Registry

Policy is data in `config/laraslice.php` under
`laraslice.queues.registry`: each entry is
`{name, job, queue, attempts, timeout, backoff}`. The shipped
entries cover the Notifications digest flush
(`FlushNotificationDigest`) and the Webhooks delivery job
(`DeliverWebhookDelivery`). A job with no entry dispatches
under the default policy (`laraslice.queues.default_policy`)
and is flagged **unregistered** wherever it surfaces.

## Dispatcher (NT-R7 port)

When the queues gate is on (`LARASLICE_QUEUES_ENABLED=true`),
the Notifications dispatch port `JobDispatcherInterface` is
rebound to `QueueJobDispatcher`: port consumers (the NT digest
flush) then run on the real queue with registry policy applied
(queue via `onQueue()`; attempts/timeout/backoff applied to
jobs that declare the standard `tries`/`timeout`/`backoff`
properties). With the gate off, NT keeps its shipped
synchronous default — zero call-site changes either way.

**Webhooks seam (honest):** `DeliverWebhookDelivery` predates
the port. WebhookService performs delivery attempts at its own
true source and the job self-dispatches its retries via
Laravel's `Dispatchable`; routing its first dispatch through
the port would change WH delivery from the proven synchronous
attempt path to queued-only and break WH behaviour/tests, so
it is NOT forced. The job IS in the registry, so whenever a
host dispatches it through the port (or a worker picks it up),
QJ policy governs it.

## Admin surface

Gate on + `queues.view`: `/queues` page and
`GET /api/queues/health|registry|failed`.
`queues.edit` additionally enables retry (`queue:retry`
semantics) and forget of failed jobs; both actions are
audited (`queues.failed_job_retried` /
`queues.failed_job_forgotten`).
