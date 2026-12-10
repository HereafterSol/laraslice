<?php

namespace LaraSlice\Slices\Webhooks\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use LaraSlice\Slices\Webhooks\Models\WebhookDelivery;
use LaraSlice\Slices\Webhooks\Services\WebhookService;

/**
 * One delivery attempt (WH-R6). The retry schedule lives on the
 * delivery row (next_attempt_at + attempts), not in queue retries:
 * a failed attempt re-dispatches this job with a delay equal to
 * the row's backoff while the delivery remains pending.
 */
class DeliverWebhookDelivery implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public int $deliveryId) {}

    public function handle(WebhookService $service): void
    {
        $delivery = WebhookDelivery::find($this->deliveryId);
        if ($delivery === null || $delivery->status !== 'pending') {
            return;
        }
        $service->attempt($delivery);
        $delivery->refresh();
        if ($delivery->status === 'pending' && $delivery->next_attempt_at !== null) {
            self::dispatch($delivery->id)->delay($delivery->next_attempt_at);
        }
    }
}
