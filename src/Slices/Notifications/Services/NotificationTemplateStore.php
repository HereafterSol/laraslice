<?php

namespace LaraSlice\Slices\Notifications\Services;

use LaraSlice\Slices\Notifications\Exceptions\NotificationException;
use LaraSlice\Slices\Notifications\Models\NotificationTemplate;

/**
 * Templates as DATA (NT-R3). Resolution order for a key:
 *   1. a stored row in notification_templates (admin-managed),
 *   2. config `laraslice.notifications.templates.<key>`.
 * Neither → notifications.template_missing.
 *
 * Rendering substitutes {placeholder} occurrences from the
 * dispatch data array; unknown placeholders are left untouched.
 */
class NotificationTemplateStore
{
    /** @return array{subject: string, body: string}|null */
    public function find(string $key): ?array
    {
        $row = NotificationTemplate::query()->where('key', $key)->first();
        if ($row !== null) {
            return ['subject' => $row->subject, 'body' => $row->body];
        }
        $cfg = config('laraslice.notifications.templates.'.$key);
        if (is_array($cfg) && isset($cfg['subject'], $cfg['body'])) {
            return ['subject' => (string) $cfg['subject'], 'body' => (string) $cfg['body']];
        }

        return null;
    }

    /** @return array{subject: string, body: string} */
    public function get(string $key): array
    {
        $template = $this->find($key);
        if ($template === null) {
            throw NotificationException::validation(
                'notifications.template_missing', 'That notification type has no template.');
        }

        return $template;
    }

    /** @param array<string, mixed> $data */
    public static function render(string $text, array $data): string
    {
        $out = $text;
        foreach ($data as $k => $v) {
            if (is_scalar($v) || $v === null) {
                $out = str_replace('{'.$k.'}', (string) $v, $out);
            }
        }

        return $out;
    }

    /** @return array{subject: string, body: string} rendered */
    public function renderTemplate(string $key, array $data): array
    {
        $template = $this->get($key);

        return [
            'subject' => self::render($template['subject'], $data),
            'body' => self::render($template['body'], $data),
        ];
    }

    /** Admin write path (notifications.edit at the controller). */
    public function put(string $key, string $subject, string $body, string $actorStamp): NotificationTemplate
    {
        $row = NotificationTemplate::query()->where('key', $key)->first();
        if ($row === null) {
            return NotificationTemplate::create([
                'key' => $key, 'subject' => $subject, 'body' => $body,
                'revision' => 1, 'created_by' => $actorStamp, 'updated_by' => $actorStamp,
            ]);
        }
        $row->forceFill([
            'subject' => $subject, 'body' => $body,
            'revision' => $row->revision + 1, 'updated_by' => $actorStamp,
        ])->save();

        return $row;
    }
}
