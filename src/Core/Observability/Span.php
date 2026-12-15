<?php

declare(strict_types=1);

namespace LaraSlice\Core\Observability;

/** One timed operation. Attributes pass the privacy gate on entry. */
final class Span
{
    /** @var array<string,string|int|float|bool> */
    public array $attributes;

    public ?int $endUnixNano = null;

    public string $status = 'unset'; // unset|ok|error

    /** @param array<string,mixed> $attributes */
    public function __construct(
        public readonly string $name,
        public readonly TraceContext $context,
        public readonly int $startUnixNano,
        array $attributes = [],
        public readonly string $kind = 'internal', // internal|server|client
    ) {
        $this->attributes = AttributeSanitizer::clean($attributes);
    }

    /** @param array<string,mixed> $attributes */
    public function setAttributes(array $attributes): void
    {
        $this->attributes = array_merge($this->attributes, AttributeSanitizer::clean($attributes));
    }

    public function end(string $status = 'ok'): void
    {
        $this->status = $status;
        $this->endUnixNano = (int) (microtime(true) * 1_000_000_000);
    }

    public function durationMs(): ?float
    {
        return $this->endUnixNano === null
            ? null
            : ($this->endUnixNano - $this->startUnixNano) / 1_000_000;
    }

    /** OTLP/JSON span shape (subset; attribute values typed). */
    public function toOtlp(): array
    {
        return [
            'traceId' => $this->context->traceId,
            'spanId' => $this->context->spanId,
            'parentSpanId' => $this->context->parentSpanId ?? '',
            'name' => $this->name,
            'kind' => ['internal' => 1, 'server' => 2, 'client' => 3][$this->kind] ?? 1,
            'startTimeUnixNano' => (string) $this->startUnixNano,
            'endTimeUnixNano' => (string) ($this->endUnixNano ?? $this->startUnixNano),
            'attributes' => self::otlpAttributes($this->attributes),
            'status' => ['code' => ['unset' => 0, 'ok' => 1, 'error' => 2][$this->status] ?? 0],
        ];
    }

    /** @param array<string,string|int|float|bool> $attrs */
    public static function otlpAttributes(array $attrs): array
    {
        $out = [];
        foreach ($attrs as $k => $v) {
            $out[] = ['key' => $k, 'value' => match (true) {
                is_bool($v) => ['boolValue' => $v],
                is_int($v) => ['intValue' => (string) $v],
                is_float($v) => ['doubleValue' => $v],
                default => ['stringValue' => (string) $v],
            }];
        }

        return $out;
    }
}
