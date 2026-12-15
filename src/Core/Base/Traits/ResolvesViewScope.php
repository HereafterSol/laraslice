<?php

namespace LaraSlice\Core\Base\Traits;

use Illuminate\Support\Facades\DB;

/**
 * View-scope clause machinery (Body v2 access) shared by
 * the web and API slice controllers.
 *
 * Resolves the signed-in viewer's scope clauses for a
 * slice — owned (the slice's declared access.own_scope
 * clauses / owner column), added (records the viewer
 * authored), or both (the union) — and judges whether a
 * loaded record falls inside them. The host controller
 * supplies ownManifest() (AppliesFieldBehaviour or its
 * own override) and sliceViewScope()
 * (AuthorizesSliceActions); both surfaces therefore
 * narrow lists and guard detail reads identically.
 */
trait ResolvesViewScope
{
    /**
     * The column that owns a record for own-scope access: the
     * manifest's declared owner_field, else user_id when the
     * slice has one. Null means the slice cannot be own-scoped.
     */
    protected function ownScopeOwnerField(): ?string
    {
        $manifest = $this->ownManifest();
        if (! empty($manifest['owner_field'])) {
            return (string) $manifest['owner_field'];
        }

        return isset($manifest['fields']['user_id']) ? 'user_id' : null;
    }

    /**
     * The clauses that narrow this slice's records to the
     * viewer's scope layer slice: owned → the own-scope
     * clauses; added → records the viewer authored; both →
     * the union; all/none → no narrowing.
     *
     * @return array<int, array{field?: string, relation?: string, key?: string, value: mixed}>
     */
    protected function viewScopeClauses(): array
    {
        return match ($this->sliceViewScope()) {
            'owned' => $this->ownScopeClauses(),
            'added' => $this->addedScopeClauses(),
            'both' => $this->mergeScopeClauses($this->ownScopeClauses(), $this->addedScopeClauses()),
            default => [],
        };
    }

    /**
     * Added-scope clauses: `added_by = viewer` when the
     * slice's table carries authorship; on a table without
     * it, the own-scope clauses are the closest faithful
     * analogue; with neither, a never-match clause (an
     * added-scope grant on an authorless, ownerless table
     * sees nothing — the source's semantics).
     *
     * @return array<int, array{field?: string, relation?: string, key?: string, value: mixed}>
     */
    protected function addedScopeClauses(): array
    {
        $manifest = $this->ownManifest();
        if (isset($manifest['fields']['added_by'])) {
            return [['field' => 'added_by', 'value' => auth()->id()]];
        }
        $own = $this->ownScopeClauses();
        if ($own !== []) {
            return $own;
        }

        return [['field' => 'id', 'value' => -1]];
    }

    /**
     * @param  array<int, array{field?: string, relation?: string, key?: string, value: mixed}>  $a
     * @param  array<int, array{field?: string, relation?: string, key?: string, value: mixed}>  $b
     * @return array<int, array{field?: string, relation?: string, key?: string, value: mixed}>
     */
    protected function mergeScopeClauses(array $a, array $b): array
    {
        $seen = [];
        $merged = [];
        foreach (array_merge($a, $b) as $clause) {
            $key = json_encode($clause);
            if ($key === false || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $merged[] = $clause;
        }

        return $merged;
    }

    /**
     * The viewer's own-scope clauses for this slice (Body v2
     * access): the manifest's declared `access.own_scope`
     * list when present — each entry is {field: <column>} or
     * {relation: <name>, key: <related column, default id>},
     * resolved against the signed-in user — else the single
     * owner-column clause ownScopeOwnerField() derives.
     * A record is the viewer's when ANY clause matches: a
     * project is its client's by client_id AND its members'
     * by the members relation; an invoice is its client's
     * via the project relation's client_id.
     *
     * @return array<int, array{field?: string, relation?: string, key?: string, value: mixed}>
     */
    protected function ownScopeClauses(): array
    {
        $manifest = $this->ownManifest();
        $declared = $manifest['access']['own_scope'] ?? null;
        if (is_array($declared) && $declared !== []) {
            $clauses = [];
            foreach ($declared as $clause) {
                if (! is_array($clause)) {
                    continue;
                }
                if (! empty($clause['field'])) {
                    $clauses[] = ['field' => (string) $clause['field'], 'value' => auth()->id()];
                } elseif (! empty($clause['relation'])) {
                    $clauses[] = ['relation' => (string) $clause['relation'], 'key' => (string) ($clause['key'] ?? 'id'), 'value' => auth()->id()];
                } elseif (! empty($clause['pivot'])) {
                    // Membership pivots (project_members,
                    // task_users…): the record is the viewer's
                    // when a pivot row links it to them. Works
                    // without an Eloquent relation on the model.
                    $clauses[] = [
                        'pivot' => (string) $clause['pivot'],
                        'foreign_key' => (string) ($clause['foreign_key'] ?? ''),
                        'user_key' => (string) ($clause['user_key'] ?? 'user_id'),
                        'value' => auth()->id(),
                    ];
                }
            }
            if ($clauses !== []) {
                return $clauses;
            }
        }
        $ownerField = $this->ownScopeOwnerField();

        return $ownerField !== null ? [['field' => $ownerField, 'value' => auth()->id()]] : [];
    }

    /**
     * Whether a loaded record IS the viewer — the slice's
     * owner/self field (manifest owner_field, else the
     * user_id column) points at the signed-in user. Backs
     * self-record access on detail routes (own hub/profile).
     */
    protected function recordIsViewerSelf(object $record): bool
    {
        $ownerField = $this->ownScopeOwnerField();
        if ($ownerField === null || ! isset($record->{$ownerField})) {
            return false;
        }

        return (int) $record->{$ownerField} === (int) auth()->id();
    }

    /**
     * Whether a loaded record belongs to the viewer under
     * the view-scope clauses (detail-route enforcement).
     */
    protected function recordMatchesOwnScope(object $record): bool
    {
        foreach ($this->viewScopeClauses() as $clause) {
            if (isset($clause['field'])) {
                if ((int) ($record->{$clause['field']} ?? 0) === (int) $clause['value']) {
                    return true;
                }
            } elseif (isset($clause['relation']) && method_exists($record, $clause['relation'])) {
                try {
                    $relation = $record->{$clause['relation']}();
                    $qualified = str_contains($clause['relation'], '.')
                        ? $clause['key']
                        : $relation->getRelated()->getTable().'.'.$clause['key'];
                    if ($relation->where($qualified, $clause['value'])->exists()) {
                        return true;
                    }
                } catch (\Throwable $e) {
                    // An unevaluable clause is unsatisfied, never an error.
                }
            } elseif (isset($clause['pivot']) && ($clause['foreign_key'] ?? '') !== '') {
                try {
                    if (DB::table((string) $clause['pivot'])
                        ->where((string) $clause['foreign_key'], $record->getKey())
                        ->where((string) ($clause['user_key'] ?? 'user_id'), $clause['value'])
                        ->exists()) {
                        return true;
                    }
                } catch (\Throwable $e) {
                    // An unevaluable clause is unsatisfied, never an error.
                }
            }
        }

        return false;
    }

    /**
     * Own-scope create: a view-own user creating a record
     * creates it for THEMSELVES — the owner column is forced
     * to the creator regardless of what the form submitted
     * (an employee applying for leave applies for herself,
     * even if the shared form carries a person picker).
     */
    protected function applyOwnScopeOnCreate(object $form): void
    {
        if (! in_array($this->sliceViewScope(), ['owned', 'both'], true)) {
            return;
        }
        $ownerField = $this->ownScopeOwnerField();
        if ($ownerField !== null && property_exists($form, $ownerField)) {
            $form->{$ownerField} = auth()->id();
        }
    }

    /**
     * Merge the view-scope clauses into list criteria: a
     * single column clause stays a plain criterion, anything
     * richer rides the service's grouped-OR __own_any
     * criterion. Shared by the web directory criteria path
     * and the API list endpoint so both narrow identically.
     *
     * @param  array<string, mixed>  $criteria
     * @return array<string, mixed>
     */
    protected function mergeViewScopeIntoCriteria(array $criteria): array
    {
        $scopeClauses = $this->viewScopeClauses();
        if (count($scopeClauses) === 1 && isset($scopeClauses[0]['field'])) {
            $criteria[$scopeClauses[0]['field']] = $scopeClauses[0]['value'];
        } elseif ($scopeClauses !== []) {
            $criteria['__own_any'] = $scopeClauses;
        }

        return $criteria;
    }

    /**
     * Whether a loaded record falls outside the viewer's
     * view scope (detail-route enforcement): only a scoped
     * grant (owned / added / both) with derivable clauses
     * restricts the record; a slice with no derivable scope
     * clauses keeps the historical unenforced behaviour.
     */
    protected function recordOutsideViewScope(object $record): bool
    {
        return in_array($this->sliceViewScope(), ['owned', 'added', 'both'], true)
            && $this->viewScopeClauses() !== []
            && ! $this->recordMatchesOwnScope($record);
    }
}
