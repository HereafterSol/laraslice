<?php

/**
 * ScopeBridge — the Scope profile of the LaraSlice
 * conformance bridge: a faithful PHP port of run_scope in
 * the standard's reference runtime (reference_runtime.py).
 * P-SCOPE: cross-scope visibility under declared grants
 * (S1–S9). Outside a grant, C7 applies unchanged: a foreign
 * row is indistinguishable from a nonexistent one. The whole
 * world (scopes, grants, rows, principals, cross-read
 * trails) rides in the meta store, written through and
 * reloaded per step.
 */

declare(strict_types=1);

namespace LaraSlice\Bridge;

use stdClass;

final class ScopeBridge
{
    /** @var array<string, mixed> */
    private array $world;

    private $persist;

    private array $given = [];

    public function run(array $vector, stdClass $vectorObj, callable $persist): array
    {
        $this->persist = $persist;
        $given = $vector['given'] ?? [];
        $this->given = is_array($given) ? $given : [];
        $clock = new BridgeClock($this->given);

        $parents = [];
        foreach (($this->given['scopes'] ?? []) as $s) {
            $parents[$s['id']] = $s['parent'] ?? null;
        }
        $rows = [];
        $rowOrder = [];
        foreach (($this->given['rows'] ?? []) as $r) {
            $rows[$r['id']] = $r;
            $rowOrder[] = $r['id'];
        }
        $principals = [];
        foreach (($this->given['principals'] ?? []) as $p) {
            $principals[$p['id']] = $p;
        }
        $this->world = [
            'parents' => $parents,
            'grants' => array_values($this->given['grants'] ?? []),
            'rows' => $rows,
            'row_order' => $rowOrder,
            'principals' => $principals,
            'trails' => [],
        ];
        $this->world = ($this->persist)($this->world);

        $result = [];
        $reads = [];
        $lists = [];
        $countsLog = [];
        $writes = [];

        // P-SCOPE's vectors carry their steps at the vector's
        // top level, not under `given` — the oracle reads
        // vector["steps"] for this profile only.
        foreach (($vector['steps'] ?? []) as $step) {
            $op = $step['op'] ?? null;
            if ($op === 'revokeGrant') {
                $this->world['grants'][$step['index']]['revoked'] = true;
                $this->world = ($this->persist)($this->world);

                continue;
            }
            $actor = $this->world['principals'][$step['actor']];
            $home = $actor['scope'];
            if (($step['claimed_scope'] ?? null) !== null && $step['claimed_scope'] !== $home) {
                if (! array_key_exists('error', $result)) {
                    $result['error'] = BridgeCommon::envelope(
                        'scope.context_claimed',
                        'forbidden',
                        'Scope context is established from the actor, not supplied by the caller.'
                    );
                }
                $this->world = ($this->persist)($this->world);

                continue;
            }
            if ($op === 'readRow') {
                $row = $this->world['rows'][$step['id']] ?? null;
                $vis = $row !== null ? $this->visible($home, $row, 'read') : null;
                if ($row === null || $vis === null) {
                    $reads[] = ['id' => $step['id'], 'found' => false];
                } else {
                    $reads[] = ['id' => $row['id'], 'found' => true, 'scope' => $row['scope'], 'kind' => $row['kind'], 'via' => $vis];
                    if ($vis === 'grant') {
                        $this->auditCrossRead($home, $actor['id'], $row['scope'], $row['kind']);
                    }
                }
            } elseif ($op === 'listRows') {
                $this->doList($step, $clock, $home, $actor, $lists, $result);
            } elseif ($op === 'countByScope') {
                $kind = $step['kind'];
                $counts = [];
                foreach ($this->world['row_order'] as $rid) {
                    $row = $this->world['rows'][$rid];
                    if (($row['kind'] ?? null) !== $kind) {
                        continue;
                    }
                    if ($this->visible($home, $row, 'count') === null) {
                        continue;
                    }
                    $counts[$row['scope']] = ($counts[$row['scope']] ?? 0) + 1;
                }
                $sortedScopes = array_keys($counts);
                sort($sortedScopes, SORT_STRING);
                foreach ($sortedScopes as $scope) {
                    if ($scope !== $home) {
                        $this->auditCrossRead($home, $actor['id'], $scope, $kind);
                    }
                }
                // Python dicts compare order-insensitively in
                // the runner; keep the map as built.
                $countsLog[] = ['counts' => $counts, 'scopes_reported' => $sortedScopes];
            } elseif ($op === 'writeRow') {
                $row = $this->world['rows'][$step['id']] ?? null;
                if ($row !== null && ($row['scope'] ?? null) === $home) {
                    $writes[] = ['id' => $step['id'], 'status' => 'ok'];
                } elseif ($row !== null && $this->coveringGrant($home, $row, 'read') !== null) {
                    $writes[] = ['id' => $step['id'], 'status' => 'rejected'];
                    if (! array_key_exists('error', $result)) {
                        $result['error'] = BridgeCommon::envelope(
                            'scope.cross_scope_write',
                            'forbidden',
                            'The scope profile grants read-only visibility; cross-scope writes are forbidden.'
                        );
                    }
                } else {
                    $writes[] = ['id' => $step['id'], 'status' => 'not_found'];
                }
            } elseif ($op === 'auditTrail') {
                $result['trail'] = $this->world['trails'][$home] ?? [];
            } else {
                throw new \RuntimeException('unsupported scope step: '.json_encode($step));
            }
            $this->world = ($this->persist)($this->world);
        }

        $result['reads'] = $reads;
        $result['lists'] = $lists;
        $result['counts_log'] = $countsLog;
        $result['writes'] = $writes;

        return $result;
    }

    private function inSubtree($scope, $root): bool
    {
        $cur = $scope;
        while ($cur !== null) {
            if ($cur === $root) {
                return true;
            }
            $cur = $this->world['parents'][$cur] ?? null;
        }

        return false;
    }

    private function coveringGrant($viewer, array $row, string $op): ?array
    {
        foreach ($this->world['grants'] as $g) {
            if (! empty($g['revoked'])) {
                continue;
            }
            if (($g['viewer_scope'] ?? null) !== $viewer) {
                continue;
            }
            if (! in_array($op, $g['ops'] ?? [], true)) {
                continue;
            }
            $kinds = $g['kinds'] ?? [];
            if (! in_array('*', $kinds, true) && ! in_array($row['kind'] ?? null, $kinds, true)) {
                continue;
            }
            $target = $g['target'] ?? [];
            if (($target['scope'] ?? null) !== null) {
                if (($row['scope'] ?? null) === $target['scope']) {
                    return $g;
                }
            } elseif (($target['subtree_of'] ?? null) !== null) {
                if ($this->inSubtree($row['scope'] ?? null, $target['subtree_of'])) {
                    return $g;
                }
            }
        }

        return null;
    }

    private function visible($viewer, array $row, string $op): ?string
    {
        if (($row['scope'] ?? null) === $viewer) {
            return 'own';
        }
        if ($this->coveringGrant($viewer, $row, $op) !== null) {
            return 'grant';
        }

        return null;
    }

    private function auditCrossRead($home, $actorId, $targetScope, $kind): void
    {
        $this->world['trails'][$home][] = [
            'action' => 'scope.cross_read',
            'actor' => $actorId,
            'viewer_scope' => $home,
            'target_scope' => $targetScope,
            'kind' => $kind,
        ];
    }

    private function doList(array $step, BridgeClock $clock, $home, array $actor, array &$lists, array &$result): void
    {
        $kind = $step['kind'];
        $visRows = [];
        foreach ($this->world['row_order'] as $rid) {
            $row = $this->world['rows'][$rid];
            if (($row['kind'] ?? null) !== $kind) {
                continue;
            }
            $vis = $this->visible($home, $row, 'list');
            if ($vis === null) {
                continue;
            }
            $visRows[] = ['id' => $row['id'], 'scope' => $row['scope'], '_via' => $vis];
        }
        $total = count($visRows);
        if (array_key_exists('page_size', $step)) {
            $now = $clock->step($step);
            if (($step['cursor'] ?? null) !== null) {
                $payload = BridgeCommon::parseCursor(
                    'scope',
                    new JObj(['kind' => $kind]),
                    $step['cursor'],
                    ['sortField' => 'walk', 'listHandle' => 'listRows', 'scope' => $home]
                );
                if ($payload === null) {
                    if (! array_key_exists('error', $result)) {
                        $result['error'] = BridgeCommon::envelope('scope.invalid_cursor', 'validation', 'That cursor is not valid for this list.');
                    }
                    $lists[] = ['kind' => $kind, 'rows' => [], 'reported_total' => $total, 'next_cursor' => null];

                    return;
                }
                $lifetime = $this->given['declared_cursor_lifetime_ms'] ?? null;
                if ($lifetime !== null && BridgeCommon::num($now) > BridgeCommon::num($payload['iat']) + BridgeCommon::num($lifetime)) {
                    if (! array_key_exists('error', $result)) {
                        $result['error'] = BridgeCommon::envelope('scope.cursor_expired', 'validation', 'That cursor has expired.');
                    }
                    $lists[] = ['kind' => $kind, 'rows' => [], 'reported_total' => $total, 'next_cursor' => null];

                    return;
                }
                $pos = $payload['k'][0];
                $rowOrder = $this->world['row_order'];
                $visRows = array_values(array_filter(
                    $visRows,
                    fn ($r) => array_search($r['id'], $rowOrder, true) > $pos
                ));
            }
            $pageSize = (int) BridgeCommon::num($step['page_size']);
            $page = array_slice($visRows, 0, $pageSize);
            $more = count($visRows) > count($page);
            $foreignScopes = [];
            foreach ($page as $r) {
                if ($r['_via'] === 'grant' && ! in_array($r['scope'], $foreignScopes, true)) {
                    $foreignScopes[] = $r['scope'];
                }
            }
            foreach ($foreignScopes as $scope) {
                $this->auditCrossRead($home, $actor['id'], $scope, $kind);
            }
            $nextCursor = null;
            if ($page !== [] && $more) {
                $lastId = $page[count($page) - 1]['id'];
                $nextCursor = BridgeCommon::mintCursor(
                    'scope',
                    new JObj(['kind' => $kind]),
                    [(int) array_search($lastId, $this->world['row_order'], true), 0],
                    $now,
                    ['sortField' => 'walk', 'listHandle' => 'listRows', 'scope' => $home]
                );
            }
            $lists[] = [
                'kind' => $kind,
                'rows' => array_map(fn ($r) => ['id' => $r['id'], 'scope' => $r['scope']], $page),
                'reported_total' => $total,
                'next_cursor' => $nextCursor,
            ];
        } else {
            $foreignScopes = [];
            foreach ($visRows as $r) {
                if ($r['_via'] === 'grant' && ! in_array($r['scope'], $foreignScopes, true)) {
                    $foreignScopes[] = $r['scope'];
                }
            }
            foreach ($foreignScopes as $scope) {
                $this->auditCrossRead($home, $actor['id'], $scope, $kind);
            }
            $lists[] = [
                'kind' => $kind,
                'rows' => array_map(fn ($r) => ['id' => $r['id'], 'scope' => $r['scope']], $visRows),
                'reported_total' => $total,
            ];
        }
    }
}
