<?php

namespace LaraSlice\Slices\Notifications\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Mail;
use LaraSlice\Slices\Notifications\Exceptions\NotificationException;
use LaraSlice\Slices\Notifications\Mail\NotificationMail;
use LaraSlice\Slices\Notifications\Models\Notification;

/**
 * Dispatch (NT-R1..R4, R6). Creates exactly one row per allowed,
 * preference-enabled channel; a disabled channel creates NO row
 * and NO send attempt (NT-I2). Immediate mail is sent through
 * Laravel Mail with a mailable built from template data;
 * digest-mode mail rows wait as digest_pending for
 * NotificationDigestService.
 */
class NotificationDispatchService
{
    public function __construct(
        protected NotificationTemplateStore $templates,
        protected NotificationPreferenceService $preferences,
    ) {}

    /**
     * @param  array<string, mixed>  $data  placeholder data
     * @return Notification[] created rows (empty when every channel is off)
     */
    public function notify(Authenticatable $recipient, string $type, array $data = [], ?Authenticatable $actor = null): array
    {
        $actor ??= $recipient;
        if (($recipient->status ?? null) !== 'active') {
            throw NotificationException::conflict('notifications.principal_not_active', 'Notifications can be sent only to an active principal.');
        }
        if ((int) $actor->id !== (int) $recipient->id && ! NotificationPreferenceService::isPrivileged($actor)) {
            throw NotificationException::forbidden('notifications.forbidden', 'That actor may not notify another principal.');
        }
        $spec = NotificationTypeRegistry::get($type); // unknown_type
        $rendered = $this->templates->renderTemplate($spec['template'], $data); // template_missing

        $stamp = NotificationPreferenceService::actorStamp($actor);
        $created = [];
        foreach (NotificationTypeRegistry::CHANNELS as $channel) {
            if (! in_array($channel, $spec['channels'], true)) {
                continue;
            }
            $pref = $this->preferences->effective((int) $recipient->id, $type, $channel);
            if (! $pref['enabled']) {
                continue; // NT-I2: no row, no send attempt.
            }
            $status = 'delivered';
            if ($channel === 'mail') {
                $status = $pref['delivery'] === 'digest' ? 'digest_pending' : 'sent';
            }
            $row = Notification::create([
                'user_id' => $recipient->id,
                'type' => $type,
                'channel' => $channel,
                'subject' => $rendered['subject'],
                'body' => $rendered['body'],
                'data' => $data,
                'status' => $status,
                'read_at' => null,
                'digest_batch_id' => null,
                'revision' => 1,
                'created_by' => $stamp,
                'updated_by' => $stamp,
            ]);
            if ($channel === 'mail' && $status === 'sent') {
                Mail::to($recipient)->send(new NotificationMail($rendered['subject'], $rendered['body'], $type));
            }
            $created[] = $row;
        }

        return $created;
    }
}
