<?php

declare(strict_types=1);

namespace LaraSlice\Core\Observability;

/**
 * W3C Trace Context (traceparent) value object.
 * Format: 00-{32 hex trace-id}-{16 hex span-id}-{2 hex flags}
 * Invalid / all-zero ids are rejected, never propagated.
 */
final class TraceContext
{
    public function __construct(
        public readonly string $traceId,
        public readonly string $spanId,
        public readonly bool $sampled = true,
        public readonly ?string $parentSpanId = null,
    ) {}

    public static function root(bool $sampled = true): self
    {
        return new self(self::hex(16), self::hex(8), $sampled);
    }

    public static function parse(?string $header): ?self
    {
        if (! is_string($header)) {
            return null;
        }
        $parts = explode('-', trim($header));
        if (count($parts) !== 4 || $parts[0] !== '00') {
            return null;
        }
        [, $traceId, $spanId, $flags] = $parts;
        if (! self::validId($traceId, 32) || ! self::validId($spanId, 16)
            || ! preg_match('/^[0-9a-f]{2}$/', $flags)) {
            return null;
        }

        return new self($traceId, $spanId, ((int) hexdec($flags) & 1) === 1);
    }

    /** Child keeps trace-id, gets a fresh span-id, remembers its parent. */
    public function child(): self
    {
        return new self($this->traceId, self::hex(8), $this->sampled, $this->spanId);
    }

    public function toHeader(): string
    {
        return '00-'.$this->traceId.'-'.$this->spanId.'-'.($this->sampled ? '01' : '00');
    }

    private static function validId(string $id, int $len): bool
    {
        return (bool) preg_match('/^[0-9a-f]{'.$len.'}$/', $id)
            && trim($id, '0') !== '';
    }

    private static function hex(int $bytes): string
    {
        do {
            $hex = bin2hex(random_bytes($bytes));
        } while (trim($hex, '0') === '');

        return $hex;
    }
}
