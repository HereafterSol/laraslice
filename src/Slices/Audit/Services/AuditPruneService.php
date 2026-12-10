<?php

namespace LaraSlice\Slices\Audit\Services;

use Illuminate\Support\Facades\DB;
use LaraSlice\Core\Audit\AuditLogger;
use LaraSlice\Slices\Audit\AuditEvents;
use LaraSlice\Slices\Audit\Exceptions\AuditException;

/**
 * Declared-retention prune (spec R5) — the ONLY removal path.
 *
 * Retention is read from config `laraslice.audit.retention_days`
 * with code default NULL: undeclared retention rejects the prune
 * (conflict), removes nothing and writes no prune entry. Declared:
 * entries older than the boundary are removed — local AND
 * imported (BF-B15) — and an audit.prune entry is written naming
 * the actor, the boundary and the counts; the prune entry's own
 * instant is the prune instant, so its own run never removes it.
 * The actor must be named; an unnamed prune is forbidden.
 */
class AuditPruneService
{
    /**
     * @return array{boundary_at: string, removed: int, removed_imported: int}
     *
     * @throws AuditException conflict (undeclared retention) / forbidden (unnamed actor)
     */
    public function prune(?string $actor): array
    {
        if ($actor === null || trim($actor) === '') {
            throw AuditException::forbidden('audit.prune_forbidden', 'Pruning requires a named actor.');
        }

        $retentionDays = config('laraslice.audit.retention_days', null);
        if ($retentionDays === null || $retentionDays === '') {
            throw AuditException::conflict('audit.retention_undeclared', 'Pruning is rejected: no retention period is declared.');
        }
        $retentionDays = (int) $retentionDays;
        if ($retentionDays < 1) {
            throw AuditException::conflict('audit.retention_undeclared', 'Pruning is rejected: no retention period is declared.');
        }

        $boundary = now()->subDays($retentionDays);
        $boundaryAt = $boundary->format('Y-m-d H:i:s');

        $base = DB::table(AuditLogger::TABLE_NAME)->where('created_at', '<', $boundaryAt);
        $removedImported = (clone $base)->where('origin', 'import')->count();
        $removed = (clone $base)->count();

        if ($removed > 0) {
            DB::table(AuditLogger::TABLE_NAME)->where('created_at', '<', $boundaryAt)->delete();
        }

        $payload = [
            'boundary_at' => $boundaryAt,
            'removed' => $removed,
            'removed_imported' => $removedImported,
        ];

        AuditLogger::record([
            'slice' => 'audit',
            'action' => AuditEvents::PRUNE,
            'actor' => $actor,
            'entity_type' => 'audit_log',
            'entity_id' => 'audit_log',
            'new_values' => $payload,
            'metadata' => $payload,
        ]);

        return $payload;
    }
}
