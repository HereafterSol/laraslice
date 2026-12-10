<?php

namespace LaraSlice\Tests\Unit\Webhooks;

use LaraSlice\Slices\Webhooks\Exceptions\WebhookException;
use LaraSlice\Slices\Webhooks\Services\SsrfValidator;
use LaraSlice\Tests\TestCase;

/**
 * SSRF guard unit tests (WH-R2). DNS is stubbed through the
 * resolver closure — no real network in any test.
 */
class SsrfValidatorTest extends TestCase
{
    private function validator(array $dns): SsrfValidator
    {
        return new SsrfValidator(static fn (string $host): array => filter_var($host, FILTER_VALIDATE_IP) ? [$host] : ($dns[$host] ?? ['93.184.216.34']));
    }

    private function expectReject(SsrfValidator $v, string $url, string $code): void
    {
        try {
            $v->validate($url);
            $this->fail("expected {$code} for {$url}");
        } catch (WebhookException $e) {
            $this->assertSame($code, $e->errorCode);
        }
    }

    public function test_private_ipv4_literal_is_rejected(): void
    {
        $this->expectReject($this->validator([]), 'https://192.168.1.10/hook', 'webhooks.ssrf_rejected');
        $this->expectReject($this->validator([]), 'https://10.0.0.5/hook', 'webhooks.ssrf_rejected');
        $this->expectReject($this->validator([]), 'https://172.16.0.9/hook', 'webhooks.ssrf_rejected');
    }

    public function test_localhost_is_rejected(): void
    {
        $this->expectReject($this->validator([]), 'https://localhost/hook', 'webhooks.ssrf_rejected');
        $this->expectReject($this->validator([]), 'https://127.0.0.1/hook', 'webhooks.ssrf_rejected');
    }

    public function test_dns_name_resolving_to_private_is_rejected(): void
    {
        $v = $this->validator(['evil.example.com' => ['10.0.0.5']]);
        $this->expectReject($v, 'https://evil.example.com/hook', 'webhooks.ssrf_rejected');
    }

    public function test_dns_name_with_any_private_address_among_many_is_rejected(): void
    {
        $v = $this->validator(['mixed.example.com' => ['93.184.216.34', '192.168.0.1']]);
        $this->expectReject($v, 'https://mixed.example.com/hook', 'webhooks.ssrf_rejected');
    }

    public function test_ipv6_loopback_and_link_local_are_rejected(): void
    {
        $this->expectReject($this->validator([]), 'https://[::1]/hook', 'webhooks.ssrf_rejected');
        $this->expectReject($this->validator([]), 'https://[fe80::1]/hook', 'webhooks.ssrf_rejected');
    }

    public function test_public_https_is_accepted(): void
    {
        $this->validator([])->validate('https://93.184.216.34/hook');
        $this->validator(['good.example.com' => ['93.184.216.34']])->validate('https://good.example.com/hook');
        $this->addToAssertionCount(1);
    }

    public function test_http_public_is_rejected_as_insecure_scheme(): void
    {
        $this->expectReject($this->validator([]), 'http://93.184.216.34/hook', 'webhooks.insecure_scheme');
    }

    public function test_http_loopback_allowed_only_with_config_flag(): void
    {
        $v = $this->validator([]);
        $this->expectReject($v, 'http://127.0.0.1:9000/hook', 'webhooks.insecure_scheme');
        config()->set('laraslice.webhooks.allow_insecure_local', true);
        $v->validate('http://127.0.0.1:9000/hook');
        // ...but http to a public host is still rejected with the flag on.
        $this->expectReject($v, 'http://93.184.216.34/hook', 'webhooks.insecure_scheme');
    }

    public function test_rebinding_recheck_uses_fresh_resolution(): void
    {
        // Registration-time resolution is public; delivery-time
        // resolution (a NEW validator pass over changed DNS) is
        // private and must reject — the guard is re-run, not cached.
        $this->validator(['flip.example.com' => ['93.184.216.34']])->validate('https://flip.example.com/hook');
        $this->expectReject($this->validator(['flip.example.com' => ['169.254.1.1']]), 'https://flip.example.com/hook', 'webhooks.ssrf_rejected');
    }
}
