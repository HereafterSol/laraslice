<?php

namespace LaraSlice\Slices\Notifications\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Mail;
use LaraSlice\Core\Audit\AuditLogger;
use LaraSlice\Slices\Notifications\Contracts\JobDispatcherInterface;
use LaraSlice\Slices\Notifications\Jobs\FlushNotificationDigest;
use LaraSlice\Slices\Notifications\Mail\NotificationMail;
use LaraSlice\Slices\Notifications\Models\Notification;
use LaraSlice\Slices\Notifications\Models\NotificationDigestBatch;

/**
 * Digest collection + flush (NT-R6). Mail rows dispatched while
 * the recipient's delivery preference is 'digest' wait as
 * digest_pending; flush() batches ALL pending rows for the user
 * into ONE digest mail. Scheduling is out of scope: flush is an
 * explicit call, an artisan command
 * (notifications:digest-flush), or a queueable job routed
 * through the NT-R7 dispatch port (queueFlush()).
 */
class NotificationDigestService
{
    /** @return Notification[] pending digest mail rows for the user */
    public function pendingFor(int $userId): array
    {
        return Notification::query()
            ->where('user_id', $userId)->where('channel', 'mail')
            ->where('status', 'digest_pending')->orderBy('id')->get()->all();
    }

    /** Route a flush through the dispatch port (NT-R7 seam). */
    public function queueFlush(int $userId): void
    {
        app(JobDispatcherInterface::class)->dispatch(new FlushNotificationDigest($userId));
    }

    /**
     * Flush now. Returns ['sent' => 0|1, 'batched' => n,
     * 'batch' => ?NotificationDigestBatch]. Nothing pending →
     * no batch, no mail (NT-R6).
     */
    public function flush(Authenticatable $recipient, ?Authenticatable $actor = null): array
    {
        $pending = $this->pendingFor((int) $recipient->id);
        if ($pending === []) {
            return ['sent' => 0, 'batched' => 0, 'batch' => null];
        }
        $stamp = $actor !== null
            ? NotificationPreferenceService::actorStamp($actor)
            : 'system:notifications';
        $subject = 'Digest: '.count($pending).' notifications';
        $body = implode("\n", array_map(static fn ($n) => $n->body, $pending));

        $batch = NotificationDigestBatch::create([
            'user_id' => $recipient->id,
            'count' => count($pending),
            'subject' => $subject,
            'body' => $body,
            'status' => 'sent',
            'revision' => 1,
            'created_by' => $stamp,
            'updated_by' => $stamp,
        ]);
        foreach ($pending as $row) {
            $row->forceFill([
                'status' => 'sent',
                'digest_batch_id' => $batch->id,
                'revision' => $row->revision + 1,
                'updated_by' => $stamp,
            ])->save();
        }

        Mail::to($recipient)->send(new NotificationMail($subject, $body, 'digest'));

        AuditLogger::record([
            'slice' => 'notifications',
            'action' => 'notifications.digest_flushed',
            'actor_id' => $actor?->id,
            'entity_type' => 'notification_digest_batch',
            'entity_id' => $batch->id,
            'metadata' => ['user_id' => (int) $recipient->id, 'count' => count($pending)],
        ]);

        return ['sent' => 1, 'batched' => count($pending), 'batch' => $batch];
    }
}
