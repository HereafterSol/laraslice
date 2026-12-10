<?php

namespace LaraSlice\Slices\Notifications\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use LaraSlice\Slices\Notifications\Services\NotificationDigestService;

/**
 * Queueable digest flush for one user (NT-R6). Dispatched via
 * the NT-R7 JobDispatcherInterface port
 * (NotificationDigestService::queueFlush) — with the shipped
 * SyncJobDispatcher it runs immediately; a QJ binding can queue
 * it for real without call-site changes.
 */
class FlushNotificationDigest implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public int $userId) {}

    public function handle(NotificationDigestService $service): void
    {
        // The recipient model is the host's configured user model
        // (resolved dynamically — no cross-slice model import).
        $model = (string) config('auth.providers.users.model');
        $user = $model !== '' ? $model::find($this->userId) : null;
        if ($user === null) {
            return;
        }
        $service->flush($user);
    }
}
