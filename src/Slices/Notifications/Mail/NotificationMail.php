<?php

namespace LaraSlice\Slices\Notifications\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * A mail built entirely from template DATA (NT-R3): subject and
 * body arrive rendered from NotificationTemplateStore — this
 * class contains no wording of its own.
 */
class NotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $subjectLine,
        public string $bodyText,
        public string $notificationType = '',
    ) {}

    public function build(): static
    {
        return $this->subject($this->subjectLine)
            ->text('notifications::mail.plain');
    }
}
