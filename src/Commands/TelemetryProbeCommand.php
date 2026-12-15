<?php

declare(strict_types=1);

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\Core\Observability\Exporters\InMemoryExporter;
use LaraSlice\Core\Observability\Telemetry;

/**
 * Observability probe: reports exporter/sampling state and proves the
 * pipeline end-to-end against an in-memory exporter (never the real
 * endpoint, never PII). Exit 1 if the probe span is not exported.
 */
class TelemetryProbeCommand extends Command
{
    use JsonOutput;

    protected $signature = 'laraslice:telemetry:probe {--format=text : text|json} {--json : Emit one JSON object instead of text}';

    protected $description = 'Probe OTel observability config + pipeline (exporter off by default; probe uses in-memory only)';

    public function handle(Telemetry $telemetry): int
    {
        $memory = new InMemoryExporter;
        $probe = new Telemetry($memory);
        $probe->beginRequest(null, 'probe-'.bin2hex(random_bytes(4)));
        $probe->span('telemetry.probe', fn () => null, ['probe' => true]);
        $probe->counter('telemetry.probe.runs', 1);
        $probe->log('info', 'telemetry probe');
        $exported = $probe->flush() && count($memory->spans()) === 1;

        $result = $telemetry->probe() + [
            'probe_span_exported' => $exported,
            'probe_trace_id' => $probe->current()?->traceId,
        ];

        if ($this->wantsJson()) {
            $this->line((string) json_encode($result, JSON_PRETTY_PRINT));
        } else {
            foreach ($result as $k => $v) {
                $this->line($k.': '.(is_bool($v) ? ($v ? 'true' : 'false') : (is_array($v) ? json_encode($v) : (string) $v)));
            }
        }

        return $exported ? self::SUCCESS : self::FAILURE;
    }
}
