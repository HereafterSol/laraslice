<?php

declare(strict_types=1);

namespace LaraSlice\Core\Observability;

use Illuminate\Support\Facades\Log;
use LaraSlice\Core\Observability\Exporters\InMemoryExporter;
use LaraSlice\Core\Observability\Exporters\NullExporter;
use LaraSlice\Core\Observability\Exporters\OtlpHttpExporter;

/**
 * SliceContract observability contract, LaraSlice seat.
 *
 * One correlation spine for traces + metrics + logs: every record
 * carries trace_id / span_id / request_id, attributes pass
 * AttributeSanitizer (no PII), and export is OFF by default
 * (NullExporter) until an operator opts in via config/env.
 * No third-party SDK dependency: the wire shape is OTLP/JSON, so any
 * OTel collector accepts it; a host may rebind TelemetryExporter to
 * the official SDK without touching call sites.
 */
final class Telemetry
{
    private ?TraceContext $current = null;

    private ?string $requestId = null;

    /** @var list<Span> */
    private array $spans = [];

    /** @var list<array> */
    private array $metrics = [];

    /** @var list<array> */
    private array $logs = [];

    public function __construct(private TelemetryExporter $exporter = new NullExporter) {}

    public static function fromConfig(): self
    {
        $cfg = (array) config('laraslice.observability', []);
        $exporter = match (strtolower((string) ($cfg['exporter'] ?? 'null'))) {
            'memory' => new InMemoryExporter,
            'otlp-http', 'otlp' => new OtlpHttpExporter(
                (string) ($cfg['endpoint'] ?? ''),
                self::parseHeaders((string) ($cfg['headers'] ?? '')),
                (float) ($cfg['timeout_seconds'] ?? 2.0),
            ),
            default => new NullExporter,
        };

        return new self($exporter);
    }

    /** @return array<string,string> "k=v,k2=v2" env format */
    private static function parseHeaders(string $raw): array
    {
        $out = [];
        foreach (explode(',', $raw) as $pair) {
            if (str_contains($pair, '=')) {
                [$k, $v] = explode('=', $pair, 2);
                $out[trim($k)] = trim($v);
            }
        }

        return $out;
    }

    public function exporter(): TelemetryExporter
    {
        return $this->exporter;
    }

    public function setExporter(TelemetryExporter $exporter): void
    {
        $this->exporter = $exporter;
    }

    public function enabled(): bool
    {
        return (bool) config('laraslice.observability.enabled', true);
    }

    /** Parent-based sampling: honour an upstream sampled flag; else ratio. */
    public function shouldSample(?TraceContext $parent): bool
    {
        if ($parent !== null) {
            return $parent->sampled;
        }
        $ratio = (float) config('laraslice.observability.sample_ratio', 1.0);
        if ($ratio >= 1.0) {
            return true;
        }
        if ($ratio <= 0.0) {
            return false;
        }

        return random_int(0, 9999) / 10000 < $ratio;
    }

    public function beginRequest(?TraceContext $parent, string $requestId): TraceContext
    {
        $this->requestId = $requestId;
        $this->current = $parent?->child()
            ?? TraceContext::root($this->shouldSample(null));
        if ($parent !== null) {
            // child() copies the parent sampled flag (parent-based).
            $this->current = new TraceContext(
                $this->current->traceId, $this->current->spanId,
                $parent->sampled, $parent->spanId
            );
        }

        return $this->current;
    }

    public function current(): ?TraceContext
    {
        return $this->current;
    }

    public function requestId(): ?string
    {
        return $this->requestId;
    }

    /** Correlation ids safe for log context / response headers. */
    public function correlation(): array
    {
        return array_filter([
            'trace_id' => $this->current?->traceId,
            'span_id' => $this->current?->spanId,
            'request_id' => $this->requestId,
        ]);
    }

    /** @param array<string,mixed> $attributes */
    public function startSpan(string $name, array $attributes = [], string $kind = 'internal'): Span
    {
        $context = $this->current?->child() ?? TraceContext::root($this->shouldSample(null));
        $span = new Span($name, $context, (int) (microtime(true) * 1_000_000_000), $attributes, $kind);
        $this->spans[] = $span;

        return $span;
    }

    /** Run $fn inside a span; records error status + rethrows. */
    public function span(string $name, callable $fn, array $attributes = []): mixed
    {
        $span = $this->startSpan($name, $attributes);
        try {
            $result = $fn($span);
            $span->end('ok');

            return $result;
        } catch (\Throwable $e) {
            $span->setAttributes(['error.type' => $e::class]); // class only, never message (may carry PII)
            $span->end('error');
            throw $e;
        }
    }

    /** @param array<string,mixed> $attributes */
    public function counter(string $name, int|float $value = 1, array $attributes = []): void
    {
        $this->metrics[] = $this->metricRecord($name, 'sum', $value, $attributes);
    }

    /** @param array<string,mixed> $attributes */
    public function histogram(string $name, float $value, array $attributes = [], string $unit = 'ms'): void
    {
        $this->metrics[] = $this->metricRecord($name, 'histogram', $value, $attributes, $unit);
    }

    private function metricRecord(string $name, string $type, int|float $value, array $attributes, string $unit = '1'): array
    {
        return [
            'name' => $name, 'type' => $type, 'value' => $value, 'unit' => $unit,
            'timeUnixNano' => (string) (int) (microtime(true) * 1_000_000_000),
            'attributes' => AttributeSanitizer::clean($attributes + $this->correlation()),
        ];
    }

    /**
     * Structured log record correlated to the current trace.
     * Also written to the Laravel log with correlation context, so
     * existing log pipelines get trace_id without a collector.
     *
     * @param  array<string,mixed>  $attributes
     */
    public function log(string $level, string $message, array $attributes = []): void
    {
        $clean = AttributeSanitizer::clean($attributes);
        $this->logs[] = [
            'timeUnixNano' => (string) (int) (microtime(true) * 1_000_000_000),
            'severityText' => strtoupper($level),
            'body' => ['stringValue' => mb_substr($message, 0, 256)],
            'traceId' => $this->current?->traceId ?? '',
            'spanId' => $this->current?->spanId ?? '',
            'attributes' => Span::otlpAttributes($clean + $this->correlation()),
        ];
        try {
            Log::log($level, $message, $clean + $this->correlation());
        } catch (\Throwable) {
            // Logging must never break the observed code path.
        }
    }

    /** Flush buffered records as one OTLP/JSON batch. Unsampled = dropped. */
    public function flush(): bool
    {
        if ($this->current !== null && ! $this->current->sampled) {
            $this->spans = $this->metrics = $this->logs = [];

            return true;
        }
        if ($this->spans === [] && $this->metrics === [] && $this->logs === []) {
            return true;
        }
        $resource = ['attributes' => Span::otlpAttributes(AttributeSanitizer::clean([
            'service.name' => (string) config('laraslice.observability.service_name', config('app.name', 'laraslice')),
            'service.version' => (string) config('laraslice.observability.service_version', ''),
            'deployment.environment' => (string) config('app.env', ''),
        ]))];
        $batch = [
            'resourceSpans' => [['resource' => $resource, 'scopeSpans' => [[
                'scope' => ['name' => 'laraslice'],
                'spans' => array_map(fn (Span $s) => $s->toOtlp(), $this->spans),
            ]]]],
            'resourceMetrics' => [['resource' => $resource, 'scopeMetrics' => [[
                'scope' => ['name' => 'laraslice'], 'metrics' => $this->metrics,
            ]]]],
            'resourceLogs' => [['resource' => $resource, 'scopeLogs' => [[
                'scope' => ['name' => 'laraslice'], 'logRecords' => $this->logs,
            ]]]],
        ];
        $this->spans = $this->metrics = $this->logs = [];

        return $this->exporter->export($batch);
    }

    /** Probe payload for `laraslice:telemetry:probe` / health checks. No secrets, no endpoint value. */
    public function probe(): array
    {
        return [
            'enabled' => $this->enabled(),
            'exporter' => $this->exporter->name(),
            'export_configured' => $this->exporter->name() !== 'null',
            'sample_ratio' => (float) config('laraslice.observability.sample_ratio', 1.0),
            'service_name' => (string) config('laraslice.observability.service_name', config('app.name', 'laraslice')),
            'correlation' => $this->correlation(),
        ];
    }
}
