<?php

namespace LaraSlice\Slices\Webhooks\Services;

use Closure;
use LaraSlice\Slices\Webhooks\Exceptions\WebhookException;

/**
 * SSRF guard (WH-R2 — critical). Used at registration AND at
 * delivery time (re-resolves and re-checks, so a DNS rebinding
 * between the two is caught). Rules:
 *  - scheme https only; http is allowed only when config
 *    laraslice.webhooks.allow_insecure_local is true AND the host
 *    resolves exclusively to loopback addresses;
 *  - the host is resolved via DNS and EVERY resolved address is
 *    checked: any private / loopback / link-local / reserved /
 *    multicast / unspecified address (v4 + v6) rejects.
 * The resolver is injectable so tests stub DNS — no real network.
 */
class SsrfValidator
{
    /** @var Closure(string): string[] */
    private Closure $resolver;

    /** @param null|Closure(string): string[] $resolver */
    public function __construct(?Closure $resolver = null)
    {
        $this->resolver = $resolver ?? static function (string $host): array {
            if (filter_var($host, FILTER_VALIDATE_IP)) {
                return [$host];
            }
            $ips = [];
            foreach (dns_get_record($host, DNS_A + DNS_AAAA) ?: [] as $rec) {
                if (! empty($rec['ip'])) {
                    $ips[] = $rec['ip'];
                }
                if (! empty($rec['ipv6'])) {
                    $ips[] = $rec['ipv6'];
                }
            }
            if ($ips === [] && $host === 'localhost') {
                return ['127.0.0.1'];
            }

            return $ips;
        };
    }

    /** @return string[] resolved addresses for a host */
    public function resolve(string $host): array
    {
        if (strtolower($host) === 'localhost') {
            return ['127.0.0.1', '::1'];
        }

        return ($this->resolver)($host);
    }

    public static function isPublicIp(string $ip): bool
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return false;
        }
        if (strlen($packed) === 4) {
            return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }
        // IPv6: reject ::1, ::, fe80::/10, fc00::/7, ff00::/8
        $b = array_values(unpack('C*', $packed));
        if ($ip === '::1' || $ip === '::') {
            return false;
        }
        if (($b[0] & 0xC0) === 0x80 && ($b[0] & 0x3F) >= 0x28 && $b[0] === 0xFE) {
            return false; // fe80::/10 (top bits checked below more strictly)
        }
        if ($b[0] === 0xFE && ($b[1] & 0xC0) === 0x80) {
            return false;
        }
        if (($b[0] & 0xFE) === 0xFC) {
            return false;
        }
        if ($b[0] === 0xFF) {
            return false;
        }

        return true;
    }

    /**
     * @throws WebhookException ssrf_rejected | insecure_scheme | invalid_input
     */
    public function validate(string $url): void
    {
        $parts = parse_url($url);
        if ($parts === false || empty($parts['host']) || empty($parts['scheme'])) {
            throw WebhookException::validation('webhooks.invalid_input', 'That URL is not valid.');
        }
        $host = trim($parts['host'], '[]');
        $ips = $this->resolve($host);
        if ($ips === []) {
            throw WebhookException::validation('webhooks.ssrf_rejected', 'That URL does not resolve to a public address.');
        }
        $scheme = strtolower($parts['scheme']);
        if ($scheme === 'http') {
            $allowLocal = filter_var(config('laraslice.webhooks.allow_insecure_local', false), FILTER_VALIDATE_BOOLEAN);
            $allLoopback = true;
            foreach ($ips as $ip) {
                $packed = @inet_pton($ip);
                $isLoop = $packed !== false && (strlen($packed) === 4 ? str_starts_with($ip, '127.') : $ip === '::1');
                if (! $isLoop) {
                    $allLoopback = false;
                }
            }
            if ($allowLocal && $allLoopback) {
                return;
            }
            throw WebhookException::validation('webhooks.insecure_scheme', 'Webhook URLs must use https.');
        }
        if ($scheme !== 'https') {
            throw WebhookException::validation('webhooks.invalid_input', 'That URL is not valid.');
        }
        foreach ($ips as $ip) {
            if (! self::isPublicIp($ip)) {
                throw WebhookException::validation('webhooks.ssrf_rejected', 'That URL resolves to a non-public address.');
            }
        }
    }
}
