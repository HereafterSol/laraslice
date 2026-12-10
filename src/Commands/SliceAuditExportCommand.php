<?php

declare(strict_types=1);

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use LaraSlice\Wizard\StudioActionLog;

/**
 * SIEM export of the Studio action log (Phase 1 item 4/9).
 *
 * Streams the append-only, hash-chained Studio action log as
 * ECS-flavoured JSON lines — one event per line — to stdout or
 * to --output, ready for a filebeat/syslog forwarder to ship
 * off-box (see docs/AUDIT-EXPORT.md). The chain is verified
 * before export; a broken chain fails the command (exit 2)
 * unless --allow-broken is given, and every event carries its
 * chain hashes so the receiving SIEM can re-verify independently.
 */
class SliceAuditExportCommand extends Command
{
    protected $signature = 'slice:audit-export {--output= : Write to this file instead of stdout} {--allow-broken : Export even when the hash chain does not verify}';

    protected $description = 'Export the hash-chained Studio action log as SIEM-consumable JSON lines';

    public function handle(): int
    {
        $chain = StudioActionLog::verifyChain();
        if (! $chain['valid'] && ! $this->option('allow-broken')) {
            fwrite(STDERR, "Audit chain verification FAILED at line {$chain['broken_at']}: {$chain['problem']} Refusing to export (use --allow-broken to export anyway).\n");

            return 2;
        }

        $out = $this->option('output')
            ? fopen((string) $this->option('output'), 'wb')
            : STDOUT;
        if ($out === false) {
            fwrite(STDERR, "Could not open output target.\n");

            return 1;
        }

        $count = 0;
        foreach (StudioActionLog::entries() as $entry) {
            $event = [
                '@timestamp' => $entry['at'] ?? null,
                'event' => ['dataset' => 'laraslice.studio', 'action' => $entry['action'] ?? null, 'kind' => 'event', 'category' => ['configuration']],
                'actor' => ['id' => $entry['actor'] ?? null],
                'target' => $entry['target'] ?? null,
                'hashes' => ['before' => $entry['before_hash'] ?? null, 'after' => $entry['after_hash'] ?? null],
                'chain' => ['prev' => $entry['prev_hash'] ?? null, 'hash' => $entry['hash'] ?? null],
            ];
            fwrite($out, json_encode($event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
            $count++;
        }
        if ($this->option('output')) {
            fclose($out);
        }

        fwrite(STDERR, "Exported {$count} event(s); chain: ".($chain['valid'] ? 'valid' : 'BROKEN')." ({$chain['chained']} chained, {$chain['legacy']} legacy).\n");

        return 0;
    }
}
