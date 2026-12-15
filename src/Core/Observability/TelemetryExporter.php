<?php

declare(strict_types=1);

namespace LaraSlice\Core\Observability;

/**
 * Exporter port. The default binding is NullExporter: telemetry is
 * correlated in-process (ids on responses + log context) and nothing
 * leaves the host until an operator explicitly configures an exporter.
 */
interface TelemetryExporter
{
    /** @param array{resourceSpans:array,resourceMetrics:array,resourceLogs:array} $batch OTLP/JSON-shaped batch */
    public function export(array $batch): bool;

    public function name(): string;
}
