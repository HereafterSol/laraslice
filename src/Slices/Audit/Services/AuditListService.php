<?php

namespace LaraSlice\Slices\Audit\Services;

use Illuminate\Support\Facades\DB;
use LaraSlice\Core\Audit\AuditLogger;
use LaraSlice\Core\Tenancy\TenantManager;
use LaraSlice\Slices\Audit\Exceptions\AuditException;

/**
 * Scope-bound list reads over the trail (spec §4 / R6, C6).
 *
 * Declared filters: actor, action, entity_kind, entity_id (all
 * exact) and at as a range (at_from / at_to, or at[from]/at[to]).
 * Any other filter is rejected. Declared sort: at ascending,
 * id ascending tiebreak. Page size clamps at 100; the total
 * matching count is reported and respects scope: entries whose
 * scope differs from the reader's current scope are invisible —
 * indistinguishable from non-existent (no count, no total).
 */
class AuditListService
{
    public const FILTERS = ['actor', 'action', 'entity_kind', 'entity_id', 'at', 'at_from', 'at_to'];

    public const MAX_PAGE_SIZE = 100;

    /**
     * @param  array<string, mixed>  $filters  raw filter input (query params, paging keys removed by caller)
     * @return array{data: array<int, array<string, mixed>>, total: int, page: int, per_page: int}
     *
     * @throws AuditException on an undeclared filter
     */
    public function list(array $filters, int $page = 1, int $perPage = 50): array
    {
        foreach ($filters as $key => $value) {
            if (! in_array($key, self::FILTERS, true)) {
                throw AuditException::validation('audit.invalid_input', 'That filter is not valid for this list.');
            }
        }

        $query = DB::table(AuditLogger::TABLE_NAME);

        // R6 scope binding.
        if (TenantManager::isEnabled()) {
            $scope = TenantManager::getCurrentTenantId();
            if ($scope === null) {
                $query->whereRaw('0 = 1');
            } else {
                $query->where('scope', (string) $scope);
            }
        }

        if (isset($filters['actor'])) {
            $query->where('actor', (string) $filters['actor']);
        }
        if (isset($filters['action'])) {
            $query->where('action', (string) $filters['action']);
        }
        if (isset($filters['entity_kind'])) {
            $query->where('entity_type', (string) $filters['entity_kind']);
        }
        if (isset($filters['entity_id'])) {
            $query->where('entity_id', (string) $filters['entity_id']);
        }
        $atFrom = $filters['at_from'] ?? (is_array($filters['at'] ?? null) ? ($filters['at']['from'] ?? null) : null);
        $atTo = $filters['at_to'] ?? (is_array($filters['at'] ?? null) ? ($filters['at']['to'] ?? null) : null);
        if (! is_array($filters['at'] ?? null) && isset($filters['at'])) {
            throw AuditException::validation('audit.invalid_input', 'That filter is not valid for this list.');
        }
        if ($atFrom !== null) {
            $query->where('created_at', '>=', (string) $atFrom);
        }
        if ($atTo !== null) {
            $query->where('created_at', '<=', (string) $atTo);
        }

        $total = (clone $query)->count();
        $perPage = max(1, min(self::MAX_PAGE_SIZE, $perPage));
        $page = max(1, $page);

        $rows = $query->orderBy('created_at', 'asc')->orderBy('id', 'asc')
            ->forPage($page, $perPage)
            ->get()
            ->map(fn ($row) => self::present($row))
            ->all();

        return ['data' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $perPage];
    }

    /** @return array<string, mixed> */
    public static function present(object $row): array
    {
        $decode = static fn ($v) => is_string($v) ? json_decode($v, true) : $v;
        $old = $decode($row->old_values ?? null);
        $new = $decode($row->new_values ?? null);

        // R3 shape: diffs maps each changed field to {from, to}.
        $diffs = null;
        if (is_array($old) || is_array($new)) {
            $diffs = [];
            foreach (array_keys(array_merge(is_array($old) ? $old : [], is_array($new) ? $new : [])) as $field) {
                $diffs[$field] = [
                    'from' => is_array($old) ? ($old[$field] ?? null) : null,
                    'to' => is_array($new) ? ($new[$field] ?? null) : null,
                ];
            }
        }

        return [
            'id' => (int) $row->id,
            'actor' => $row->actor ?? null,
            'action' => $row->action ?? null,
            'slice' => $row->slice ?? null,
            'entity_kind' => $row->entity_type ?? null,
            'entity_type' => $row->entity_type ?? null,
            'entity_id' => $row->entity_id ?? null,
            'old_values' => $old,
            'new_values' => $new,
            'diffs' => $diffs,
            'scope' => $row->scope ?? null,
            'origin' => $row->origin ?? 'local',
            'source' => $row->source ?? null,
            'actor_id' => $row->actor_id ?? null,
            'actor_email' => $row->actor_email ?? null,
            'ip' => $row->ip_address ?? null,
            'ip_address' => $row->ip_address ?? null,
            'user_agent' => $row->user_agent ?? null,
            'metadata' => $decode($row->metadata ?? null),
            'at' => isset($row->created_at) ? (string) $row->created_at : null,
            'created_at' => isset($row->created_at) ? (string) $row->created_at : null,
        ];
    }
}
