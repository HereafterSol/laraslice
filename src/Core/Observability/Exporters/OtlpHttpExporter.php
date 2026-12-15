<?php

declare(strict_types=1);

namespace LaraSlice\Core\Observability\Exporters;

use Illuminate\Support\Facades\Http;
use LaraSlice\Core\Observability\TelemetryExporter;

/**
 * OTLP/HTTP JSON exporter. Only ever constructed when config sets
 * observability.exporter=otlp-http AND an endpoint; headers come from
 * config/env (never logged). Failures are swallowed (return false) —
 * telemetry must never break the request it observes.
 *
 * A real OTLP collector exposes one endpoint per signal
 * (POST {base}/v1/traces|metrics|logs, each body carrying only its own
 * resource* key), so the combined in-memory batch is split here. The
 * configured endpoint may be the collector base (http://host:4318) or a
 * full signal URL (http://host:4318/v1/traces); both normalise to base.
 */
final class OtlpHttpExporter implements TelemetryExporter
{
    /** @param array<string,string> $headers */
    public function __construct(
        private readonly string $endpoint,
        private readonly array $headers = [],
        private readonly float $timeoutSeconds = 2.0,
    ) {}

    public function export(array $batch): bool
    {
        if ($this->endpoint === '') {
            return false;
        }
        $base = preg_replace('#/v1/(traces|metrics|logs)/?$#', '', rtrim($this->endpoint, '/')) ?? '';
        $signals = [
            'traces' => ['resourceSpans', 'scopeSpans', 'spans'],
            'metrics' => ['resourceMetrics', 'scopeMetrics', 'metrics'],
            'logs' => ['resourceLogs', 'scopeLogs', 'logRecords'],
        ];
        $ok = true;
        $sent = 0;
        foreach ($signals as $signal => [$resourceKey, $scopeKey, $itemsKey]) {
            $items = $batch[$resourceKey][0][$scopeKey][0][$itemsKey] ?? [];
            if ($items === []) {
                continue; // never POST an empty signal to a collector
            }
            $sent++;
            try {
                $response = Http::timeout($this->timeoutSeconds)
                    ->withHeaders($this->headers + ['Content-Type' => 'application/json'])
                    ->post($base.'/v1/'.$signal, [$resourceKey => $batch[$resourceKey]]);
                $ok = $ok && $response->successful();
            } catch (\Throwable) {
                $ok = false;
            }
        }

        return $sent > 0 && $ok;
    }

    public function name(): string
    {
        return 'otlp-http';
    }
}
