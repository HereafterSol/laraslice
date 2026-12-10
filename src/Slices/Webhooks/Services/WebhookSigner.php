<?php

namespace LaraSlice\Slices\Webhooks\Services;

use LaraSlice\Slices\Webhooks\Exceptions\WebhookException;

/**
 * Delivery signing (WH-R4): HMAC-SHA256 over "<timestamp>.<body>",
 * hex-encoded, sent as X-Laraslice-Signature with
 * X-Laraslice-Timestamp. Verification is constant-time and
 * enforces the replay window (default 300 s, config
 * laraslice.webhooks.replay_window_seconds).
 */
class WebhookSigner
{
    public static function sign(string $secret, int $timestamp, string $body): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    public static function replayWindowSeconds(): int
    {
        return (int) config('laraslice.webhooks.replay_window_seconds', 300);
    }

    /**
     * @throws WebhookException replay_window | signature_invalid
     */
    public static function verify(string $secret, int $timestamp, string $body, string $signature, ?int $now = null): bool
    {
        $now ??= time();
        if (abs($now - $timestamp) > self::replayWindowSeconds()) {
            throw WebhookException::validation('webhooks.replay_window', 'That signature is outside the replay window.');
        }
        if (! hash_equals(self::sign($secret, $timestamp, $body), $signature)) {
            throw new WebhookException('webhooks.signature_invalid', 'unauthenticated', 'That signature is not valid.');
        }

        return true;
    }
}
