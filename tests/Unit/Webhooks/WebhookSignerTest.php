<?php

namespace LaraSlice\Tests\Unit\Webhooks;

use LaraSlice\Slices\Webhooks\Exceptions\WebhookException;
use LaraSlice\Slices\Webhooks\Services\WebhookSigner;
use LaraSlice\Tests\TestCase;

/**
 * Signing tests (WH-R4) with a known-answer vector.
 */
class WebhookSignerTest extends TestCase
{
    public function test_known_answer_signature_vector(): void
    {
        // secret "whsec_test_123", ts 1767225600000, body {"id":1}
        // Known answer (computed independently with Python hmac):
        // 0e08d2b453198ec60d7fd032336cdeaa9b13664f5d45e238b6f302bf6bc55b8e
        $sig = WebhookSigner::sign('whsec_test_123', 1767225600000, '{"id":1}');
        $this->assertSame('0e08d2b453198ec60d7fd032336cdeaa9b13664f5d45e238b6f302bf6bc55b8e', $sig);
    }

    public function test_verify_accepts_valid_signature_within_window(): void
    {
        $ts = 1767225600000;
        $sig = WebhookSigner::sign('s3cret', $ts, 'body');
        $this->assertTrue(WebhookSigner::verify('s3cret', $ts, 'body', $sig, $ts + 60));
    }

    public function test_verify_rejects_tampered_signature(): void
    {
        $ts = 1767225600000;
        try {
            WebhookSigner::verify('s3cret', $ts, 'body', str_repeat('0', 64), $ts);
            $this->fail('expected signature_invalid');
        } catch (WebhookException $e) {
            $this->assertSame('webhooks.signature_invalid', $e->errorCode);
        }
    }

    public function test_verify_rejects_outside_replay_window_even_with_valid_hmac(): void
    {
        $ts = 1767225600000;
        $sig = WebhookSigner::sign('s3cret', $ts, 'body');
        try {
            WebhookSigner::verify('s3cret', $ts, 'body', $sig, $ts + 600);
            $this->fail('expected replay_window');
        } catch (WebhookException $e) {
            $this->assertSame('webhooks.replay_window', $e->errorCode);
        }
    }
}
