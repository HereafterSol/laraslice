<?php

namespace LaraSlice\Slices\Webhooks\Services;

use LaraSlice\Slices\Audit\AuditEvents;

/**
 * The subscribable event catalogue (WH-R1/WH-R5): data, not code
 * paths. Sourced from events that actually fire today — the Audit
 * slice's wired security events (AuditEvents::all()) plus the
 * core lifecycle events emitted by the Users / Party / ApiTokens
 * slices. Endpoints subscribe by name; an unknown name is
 * rejected at registration.
 */
class WebhookEventCatalogue
{
    /** @return string[] every subscribable event name, sorted */
    public static function all(): array
    {
        $events = array_merge(AuditEvents::all(), [
            'user.created',
            'user.updated',
            'user.status_changed',
            'party.created',
            'party.membership_granted',
            'apitokens.token_issued',
            'apitokens.token_revoked',
        ]);
        $events = array_values(array_unique($events));
        sort($events);

        return $events;
    }

    public static function knows(string $event): bool
    {
        return in_array($event, self::all(), true);
    }
}
