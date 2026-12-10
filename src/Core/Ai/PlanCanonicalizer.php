<?php

declare(strict_types=1);

namespace LaraSlice\Core\Ai;

/**
 * Deterministic plan & argument canonicaliser for C11 / P-AI-CONSUMER (v0.1 DRAFT).
 *
 * Guarantees identical SHA-256 digests across PHP versions, JSON encoders,
 * and key-ordering differences by normalizing encodings, numbers, and map keys
 * recursively before serializing compact UTF-8 JSON.
 */
final class PlanCanonicalizer
{
    public const DIGEST_PREFIX = 'sha256:';

    /** Canonicalise any arbitrary value (arrays, scalars, objects) recursively. */
    public static function normalize(mixed $value): mixed
    {
        if (is_string($value)) {
            $lf = str_replace(["\r\n", "\r"], "\n", $value);
            if (class_exists(\Normalizer::class) && \Normalizer::isNormalized($lf, \Normalizer::FORM_C) === false) {
                $normalized = \Normalizer::normalize($lf, \Normalizer::FORM_C);
                if (is_string($normalized)) {
                    return $normalized;
                }
            }

            return $lf;
        }

        if (is_float($value)) {
            if ($value == 0.0) {
                return 0;
            }

            return $value;
        }

        if (is_int($value) || is_bool($value) || $value === null) {
            return $value;
        }

        if (is_object($value)) {
            $value = method_exists($value, 'toArray')
                ? $value->toArray()
                : get_object_vars($value);
        }

        if (! is_array($value)) {
            return (string) $value;
        }

        if (array_is_list($value)) {
            return array_map(static fn (mixed $item): mixed => self::normalize($item), $value);
        }

        $out = [];
        foreach ($value as $k => $v) {
            $out[(string) self::normalize((string) $k)] = self::normalize($v);
        }
        ksort($out, SORT_STRING);

        return $out;
    }

    /** Encode payload into deterministic compact UTF-8 JSON. */
    public static function canonicalJson(mixed $payload): string
    {
        $normalized = self::normalize($payload);

        return (string) json_encode(
            $normalized,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR
        );
    }

    /** Compute prefixed SHA-256 digest (`sha256:<hex>`) over canonical JSON. */
    public static function hash(mixed $payload): string
    {
        return self::DIGEST_PREFIX.hash('sha256', self::canonicalJson($payload));
    }

    /** Verify that a supplied payload matches an expected canonical digest. */
    public static function matches(mixed $payload, string $expectedHash): bool
    {
        if ($expectedHash === '') {
            return false;
        }

        return hash_equals($expectedHash, self::hash($payload));
    }
}
