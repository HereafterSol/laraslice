<?php

declare(strict_types=1);

namespace LaraSlice\Core\Observability\Exporters;

use LaraSlice\Core\Observability\TelemetryExporter;

/** Default: drop everything. Export is opt-in, never accidental. */
final class NullExporter implements TelemetryExporter
{
    public function export(array $batch): bool
    {
        return true;
    }

    public function name(): string
    {
        return 'null';
    }
}
