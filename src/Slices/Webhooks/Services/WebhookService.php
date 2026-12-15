<?php

namespace LaraSlice\Slices\Webhooks\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use LaraSlice\Core\Audit\AuditLogger;
use LaraSlice\Core\Security\Access;
use LaraSlice\Slices\Webhooks\Exceptions\WebhookException;
use LaraSlice\Slices\Webhooks\Models\WebhookDelivery;
use LaraSlice\Slices\Webhooks\Models\WebhookEndpoint;

/**
 * The Webhooks slice service (SliceContract declaration 0.1.0):
 * register / disable / dispatch / attempt / redrive.
 * Backoff (WH-R6): 60 s, 300 s, 1500 s, capped at 1500 s.
 * Max attempts: config laraslice.webhooks.max_attempts (default 5).
 */
class WebhookService
{
    /** Human labels for stored slugs (S0 leak-kill: raw enums never reach admins). */
    public static function statusLabel(?string $status): string
    {
        return match ($status) {
            'active' => 'Active',
            'disabled' => 'Disabled',
            'pending' => 'Awaiting delivery',
            'delivered' => 'Delivered',
            'dead' => 'Failed permanently',
            'failed' => 'Failed',
            default => $status ? ucfirst(str_replace('_', ' ', $status)) : '—',
        };
    }

    public static function eventLabel(?string $event): string
    {
        return $event ? ucfirst(str_replace(['.', '_'], ' ', $event)) : '—';
    }

    /** Declared default retry schedule; the effective schedule resolves through WebhookSettings (config + Settings-store overrides within ceilings). */
    public const BACKOFF_SECONDS = [60, 300, 1500];

    public function __construct(protected SsrfValidator $ssrf) {}

    public static function actorStamp(Authenticatable $actor): string
    {
        return 'principal:'.$actor->id;
    }

    public static function isPrivileged(?Authenticatable $actor): bool
    {
        if ($actor === null) {
            return false;
        }

        return Access::isSuperAdmin($actor)
            || Access::isSuperDev($actor)
            || Access::allows($actor, 'webhooks.edit');
    }

    public static function maxAttempts(): int
    {
        return max(1, (int) config('laraslice.webhooks.max_attempts', 5));
    }

    /** @param string[] $events */
    public function register(Authenticatable $owner, string $url, array $events, string $secret, ?Authenticatable $actor = null): WebhookEndpoint
    {
        $actor ??= $owner;
        if (($owner->status ?? null) !== 'active') {
            throw WebhookException::conflict('webhooks.principal_not_active', 'Endpoints can be registered only to an active principal.');
        }
        if ($actor->id !== $owner->id && ! self::isPrivileged($actor)) {
            throw WebhookException::forbidden('webhooks.forbidden', 'That actor may not register endpoints for another principal.');
        }
        $events = array_values(array_unique(array_map(static fn ($e) => (string) $e, $events)));
        if ($events === [] || trim($secret) === '') {
            throw WebhookException::validation('webhooks.invalid_input', 'That input is not valid for this operation.');
        }
        foreach ($events as $event) {
            if (! WebhookEventCatalogue::knows($event)) {
                throw WebhookException::validation('webhooks.unknown_event', 'That event is not in the catalogue.');
            }
        }
        $this->ssrf->validate($url);

        $endpoint = WebhookEndpoint::create([
            'user_id' => $owner->id,
            'url' => $url,
            'secret_encrypted' => Crypt::encryptString($secret),
            'secret_hash' => hash('sha256', $secret),
            'events' => $events,
            'status' => 'active',
            'revision' => 1,
            'created_by' => self::actorStamp($actor),
            'updated_by' => self::actorStamp($actor),
        ]);

        AuditLogger::record([
            'slice' => 'webhooks',
            'action' => 'webhooks.endpoint_created',
            'actor_id' => $actor->id,
            'entity_type' => 'webhook_endpoint',
            'entity_id' => $endpoint->id,
            'metadata' => ['url' => $url, 'events' => $events],
        ]);

        return $endpoint;
    }

    public function disable(WebhookEndpoint $endpoint, Authenticatable $actor): WebhookEndpoint
    {
        if ((int) $endpoint->user_id !== (int) $actor->id && ! self::isPrivileged($actor)) {
            throw WebhookException::forbidden('webhooks.forbidden', 'That actor may not manage this endpoint.');
        }
        $endpoint->forceFill([
            'status' => 'disabled',
            'revision' => $endpoint->revision + 1,
            'updated_by' => self::actorStamp($actor),
        ])->save();

        AuditLogger::record([
            'slice' => 'webhooks',
            'action' => 'webhooks.endpoint_disabled',
            'actor_id' => $actor->id,
            'entity_type' => 'webhook_endpoint',
            'entity_id' => $endpoint->id,
            'metadata' => [],
        ]);

        return $endpoint;
    }

    /**
     * Create one pending signed delivery per subscribed active
     * endpoint (WH-R5/R8). Idempotency: same key + same body per
     * endpoint returns the existing delivery; different body is a
     * conflict.
     *
     * @return WebhookDelivery[]
     */
    public function dispatch(string $event, string $payload, ?Authenticatable $actor = null, ?string $idempotencyKey = null): array
    {
        if (! WebhookEventCatalogue::knows($event)) {
            throw WebhookException::validation('webhooks.unknown_event', 'That event is not in the catalogue.');
        }
        $idempotencyKey ??= hash('sha256', $event.'|'.$payload.'|'.now()->getTimestampMs());
        $stamp = $actor !== null ? self::actorStamp($actor) : 'system:webhooks';
        $created = [];
        $endpoints = WebhookEndpoint::query()->where('status', 'active')->orderBy('id')->get();
        foreach ($endpoints as $endpoint) {
            if (! $endpoint->subscribesTo($event)) {
                continue;
            }
            $existing = WebhookDelivery::query()
                ->where('endpoint_id', $endpoint->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existing !== null) {
                if ($existing->event === $event && $existing->payload === $payload) {
                    $created[] = $existing;

                    continue;
                }
                throw WebhookException::conflict('webhooks.idempotency_conflict', 'That idempotency key was already used with a different request.');
            }
            $secret = Crypt::decryptString($endpoint->secret_encrypted);
            $ts = now()->getTimestamp();
            $created[] = WebhookDelivery::create([
                'endpoint_id' => $endpoint->id,
                'event' => $event,
                'payload' => $payload,
                'idempotency_key' => $idempotencyKey,
                'attempts' => 0,
                'next_attempt_at' => null,
                'status' => 'pending',
                'signature' => WebhookSigner::sign($secret, $ts, $payload),
                'signature_timestamp' => $ts,
                'revision' => 1,
                'created_by' => $stamp,
                'updated_by' => $stamp,
            ]);
        }

        return $created;
    }

    /**
     * Perform one delivery attempt over HTTP (WH-R2 re-check +
     * WH-R6). Redirects are NOT followed. Transport is Laravel's
     * Http client, so tests use Http::fake — never real network.
     */
    public function attempt(WebhookDelivery $delivery, ?Authenticatable $actor = null): WebhookDelivery
    {
        if ($delivery->status !== 'pending') {
            throw WebhookException::conflict('webhooks.delivery_not_pending', 'That delivery is not pending.');
        }
        $endpoint = $delivery->endpoint;
        // DNS-rebinding aware: re-validate at delivery time. A URL
        // that now fails the guard fails the attempt without any
        // request being made.
        try {
            $this->ssrf->validate($endpoint->url);
        } catch (WebhookException $e) {
            return $this->recordFailure($delivery, null, 'ssrf_rejected: '.$e->getMessage(), $actor);
        }
        try {
            $response = Http::timeout(10)
                ->withOptions(['allow_redirects' => false])
                ->withHeaders([
                    'X-Laraslice-Signature' => $delivery->signature,
                    'X-Laraslice-Timestamp' => (string) $delivery->signature_timestamp,
                    'X-Laraslice-Event' => $delivery->event,
                    'Content-Type' => 'application/json',
                ])
                ->withBody($delivery->payload, 'application/json')
                ->post($endpoint->url);
            $code = $response->status();
            $excerpt = mb_substr((string) $response->body(), 0, 500);
            if ($code >= 200 && $code < 300) {
                $delivery->forceFill([
                    'status' => 'delivered',
                    'response_code' => $code,
                    'response_excerpt' => $excerpt,
                    'next_attempt_at' => null,
                    'updated_by' => $actor !== null ? self::actorStamp($actor) : 'system:webhooks',
                ])->save();

                return $delivery;
            }

            return $this->recordFailure($delivery, $code, $excerpt, $actor);
        } catch (\Throwable $e) {
            return $this->recordFailure($delivery, null, mb_substr($e->getMessage(), 0, 500), $actor);
        }
    }

    private function recordFailure(WebhookDelivery $delivery, ?int $code, ?string $excerpt, ?Authenticatable $actor): WebhookDelivery
    {
        $attempts = $delivery->attempts + 1;
        $dead = $attempts >= self::maxAttempts();
        // Retry schedule: declared config, overridable from the
        // Settings workspace within ceilings (WebhookSettings).
        $backoff = WebhookSettings::backoff();
        $delivery->forceFill([
            'attempts' => $attempts,
            'status' => $dead ? 'dead' : 'pending',
            'response_code' => $code,
            'response_excerpt' => $excerpt,
            'next_attempt_at' => $dead ? null : now()->addSeconds($backoff[min($attempts - 1, count($backoff) - 1)]),
            'updated_by' => $actor !== null ? self::actorStamp($actor) : 'system:webhooks',
        ])->save();

        if ($dead) {
            AuditLogger::record([
                'slice' => 'webhooks',
                'action' => 'webhooks.delivery_dead',
                'actor_id' => $actor?->id,
                'entity_type' => 'webhook_delivery',
                'entity_id' => $delivery->id,
                'metadata' => ['endpoint_id' => $delivery->endpoint_id, 'event' => $delivery->event, 'attempts' => $attempts],
            ]);
        }

        return $delivery;
    }

    public function redrive(WebhookDelivery $delivery, Authenticatable $actor): WebhookDelivery
    {
        $endpoint = $delivery->endpoint;
        if ($endpoint !== null && (int) $endpoint->user_id !== (int) $actor->id && ! self::isPrivileged($actor)) {
            throw WebhookException::forbidden('webhooks.forbidden', 'That actor may not redrive this delivery.');
        }
        if (! in_array($delivery->status, ['dead', 'failed'], true)) {
            throw WebhookException::conflict('webhooks.delivery_not_redrivable', 'Only a dead or failed delivery can be redriven.');
        }
        $delivery->forceFill([
            'status' => 'pending',
            'attempts' => 0,
            'next_attempt_at' => null,
            'revision' => $delivery->revision + 1,
            'updated_by' => self::actorStamp($actor),
        ])->save();

        AuditLogger::record([
            'slice' => 'webhooks',
            'action' => 'webhooks.delivery_redriven',
            'actor_id' => $actor->id,
            'entity_type' => 'webhook_delivery',
            'entity_id' => $delivery->id,
            'metadata' => ['endpoint_id' => $delivery->endpoint_id],
        ]);

        return $delivery;
    }

    /** Metadata view: never contains secret material (WH-I1). */
    public static function presentEndpoint(WebhookEndpoint $endpoint): array
    {
        return [
            'id' => $endpoint->id,
            'user_id' => (int) $endpoint->user_id,
            'url' => $endpoint->url,
            'events' => array_values((array) $endpoint->events),
            'secret_hash' => $endpoint->secret_hash,
            'status' => $endpoint->status,
            'revision' => (int) $endpoint->revision,
        ];
    }

    public static function presentDelivery(WebhookDelivery $delivery): array
    {
        return [
            'id' => $delivery->id,
            'endpoint_id' => (int) $delivery->endpoint_id,
            'event' => $delivery->event,
            'status' => $delivery->status,
            'attempts' => (int) $delivery->attempts,
            'next_attempt_at' => $delivery->next_attempt_at?->toIso8601String(),
            'response_code' => $delivery->response_code,
            'signature' => $delivery->signature,
        ];
    }
}
