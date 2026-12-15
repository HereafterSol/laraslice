<?php

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\Slices\Notifications\Services\NotificationDigestService;
use LaraSlice\Slices\Users\Models\User;

/**
 * Flush collected digest notifications (NT-R6): for every user
 * with digest_pending mail rows (or one --user), send the single
 * batched digest mail. Scheduling is the host's cron/queue
 * concern; this command is the flush trigger.
 */
class NotificationsDigestFlushCommand extends Command
{
    use JsonOutput;

    /** Round 2 WS4: --json emits the generic envelope (see JsonOutput). */
    protected bool $jsonEnvelope = true;

    protected $signature = 'notifications:digest-flush
        {--user= : Flush only this user id} {--json : Emit one JSON object instead of text}';

    protected $description = 'Send batched digest mails for users with pending digest notifications';

    public function handle(NotificationDigestService $service): int
    {
        $query = User::query()->where('status', 'active');
        if ($this->option('user')) {
            $query->where('id', (int) $this->option('user'));
        }
        $sent = 0;
        $batched = 0;
        foreach ($query->get() as $user) {
            $result = $service->flush($user);
            $sent += $result['sent'];
            $batched += $result['batched'];
        }
        $this->info("Digest flush complete: {$sent} digest mail(s), {$batched} notification(s) batched.");

        return self::SUCCESS;
    }
}
