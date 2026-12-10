<?php

namespace LaraSlice\Slices\QueuesJobs\Services;

use Illuminate\Support\Facades\DB;

/**
 * Queue health summary (QJ-R7): read-only counts computed from
 * the queue runtime's own tables — pending per queue from
 * `jobs`, failed total from `failed_jobs`, and the age of the
 * oldest pending job. Writes nothing, audits nothing (QJ-I6).
 */
class QueueHealthService
{
    /**
     * @return array{queues: array<string, int>, pending_total: int, failed_total: int, oldest_pending_age_seconds: ?int}
     */
    public function summary(?int $now = null): array
    {
        $now ??= time();

        $queues = [];
        foreach (DB::table('jobs')->selectRaw('queue, COUNT(*) as aggregate')->groupBy('queue')->orderBy('queue')->get() as $row) {
            $queues[(string) $row->queue] = (int) $row->aggregate;
        }

        $oldest = DB::table('jobs')->min('created_at');
        $age = $oldest === null ? null : max(0, $now - (int) $oldest);

        return [
            'queues' => $queues,
            'pending_total' => (int) array_sum($queues),
            'failed_total' => (int) DB::table('failed_jobs')->count(),
            'oldest_pending_age_seconds' => $age,
        ];
    }
}
