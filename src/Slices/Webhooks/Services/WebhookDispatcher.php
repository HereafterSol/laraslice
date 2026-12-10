<?php

namespace LaraSlice\Slices\Webhooks\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Schema;
use LaraSlice\Slices\Webhooks\Models\WebhookDelivery;
use Throwable;

/**
 * The one dispatch hook other slices call (WH-R5):
 * WebhookDispatcher::dispatch(event, payload, actor, key).
 * Never-break by design: with no webhooks tables or no endpoints
 * it is a no-op, and any failure is swallowed at this boundary so
 * a webhook problem can never break the source operation — the
 * delivery rows themselves are the durable record once created.
 */
class WebhookDispatcher
{
    public function __construct(protected WebhookService $service) {}

    /**
     * @param  array<string, mixed>|string  $payload
     * @return WebhookDelivery[]
     */
    public function dispatch(string $event, array|string $payload, ?Authenticatable $actor = null, ?string $idempotencyKey = null): array
    {
        try {
            if (! Schema::hasTable('webhook_endpoints')) {
                return [];
            }
            $body = is_string($payload) ? $payload : (string) json_encode($payload);

            return $this->service->dispatch($event, $body, $actor, $idempotencyKey);
        } catch (Throwable) {
            return [];
        }
    }

    public static function dispatchEvent(string $event, array|string $payload, ?Authenticatable $actor = null, ?string $idempotencyKey = null): array
    {
        return app(self::class)->dispatch($event, $payload, $actor, $idempotencyKey);
    }
}
