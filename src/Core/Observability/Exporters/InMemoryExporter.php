<?php

declare(strict_types=1);

namespace LaraSlice\Core\Observability\Exporters;

use LaraSlice\Core\Observability\TelemetryExporter;

/** Tests / probe: keeps batches in-process for assertion. Never for prod volume. */
final class InMemoryExporter implements TelemetryExporter
{
    /** @var list<array> */
    public array $batches = [];

    public function export(array $batch): bool
    {
        $this->batches[] = $batch;

        return true;
    }

    public function name(): string
    {
        return 'memory';
    }

    /** Flat list of exported spans across all batches. */
    public function spans(): array
    {
        $spans = [];
        foreach ($this->batches as $b) {
            foreach ($b['resourceSpans'][0]['scopeSpans'][0]['spans'] ?? [] as $s) {
                $spans[] = $s;
            }
        }

        return $spans;
    }
}
