<?php

declare(strict_types=1);

namespace LaraSlice\Core\Observability;

/**
 * Privacy gate for every telemetry attribute (spans, metrics, logs).
 *
 * Telemetry must never become a PII side-channel: keys that look like
 * identity / credential / contact data are dropped, string values that
 * look like an email, bearer token or long secret are dropped, and
 * cardinality is capped (key count + value length). Dropping — not
 * hashing — is deliberate: a hash of an email is still linkable.
 */
final class AttributeSanitizer
{
    private const DENY_KEY = '/(email|e_mail|password|passwd|secret|token|api[_-]?key|authorization|cookie|session|name|phone|mobile|address|dob|date_of_birth|ip[_-]?address|user[_-]?agent|query|string|body|payload|national|passport|iban|card|(^|[._-])ip([._-]|$))/i';

    /** Exact OTel resource keys that must survive the deny regex (service.name contains "name"). */
    private const ALLOW_KEY = ['service.name', 'service.version', 'deployment.environment'];

    private const MAX_KEYS = 32;

    private const MAX_VALUE = 128;

    /** @param array<string,mixed> $attributes @return array<string,string|int|float|bool> */
    public static function clean(array $attributes): array
    {
        $out = [];
        foreach ($attributes as $key => $value) {
            if (count($out) >= self::MAX_KEYS) {
                break;
            }
            $key = (string) $key;
            if (! in_array($key, self::ALLOW_KEY, true) && preg_match(self::DENY_KEY, $key)) {
                continue;
            }
            if (is_bool($value) || is_int($value) || is_float($value)) {
                $out[$key] = $value;

                continue;
            }
            if (! is_string($value)) {
                continue; // arrays/objects never exported
            }
            $value = trim($value);
            if ($value === '' || self::looksSensitive($value)) {
                continue;
            }
            $out[$key] = mb_substr($value, 0, self::MAX_VALUE);
        }

        return $out;
    }

    private static function looksSensitive(string $value): bool
    {
        return (bool) preg_match('/[^\s@]+@[^\s@]+\.[^\s@]+/', $value)          // email
            || (bool) preg_match('/^(Bearer|Basic)\s+/i', $value)                 // auth header
            || (bool) preg_match('/^[A-Za-z0-9_\-]{40,}$/', $value)               // long secret-ish token
            || (bool) preg_match('/\b\d{13,19}\b/', $value);                      // card-like digits
    }
}
