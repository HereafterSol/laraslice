<?php

/**
 * CrossBridge — cross-slice vectors (users × audit) of the
 * LaraSlice conformance bridge: a faithful PHP port of
 * run_cross in the standard's reference runtime
 * (reference_runtime.py). Steps address two slices against
 * ONE shared state: a Users transition and its Audit entry
 * commit together or not at all (§7.2 atomic group, Audit
 * R4). Principals persist in bridge_principals, entries in
 * bridge_entries; observations are namespaced per slice.
 */

declare(strict_types=1);

namespace LaraSlice\Bridge;

use stdClass;

final class CrossBridge
{
    private const LEGAL_TRANSITIONS = [
        'invited>active',
        'active>suspended',
        'suspended>active',
        'invited>deactivated',
        'active>deactivated',
        'suspended>deactivated',
        'deactivated>active',
        'deactivated>anonymised',
        'anonymised>purged',
    ];

    /** @var array<string, mixed> */
    private array $world;

    private $persist;

    public function run(array $vector, stdClass $vectorObj, callable $persist): array
    {
        $this->persist = $persist;
        $given = $vector['given'] ?? [];
        $givenObj = $vectorObj->given ?? new stdClass;
        $clock = new BridgeClock(is_array($given) ? $given : []);

        $principals = [];
        $seed = function (array $row) use (&$principals): int {
            $r = [
                'revision' => 1,
                'status_actor' => null,
                'created_by' => null,
                'invited_at' => null,
                'activated_at' => null,
                'anonymised_at' => null,
                'purged_at' => null,
                'deleted_at' => null,
                'created_at' => null,
            ];
            foreach ($row as $k => $v) {
                $r[$k] = $v;
            }
            $principals[$r['id']] = $r;

            return (int) BridgeCommon::num($r['id']);
        };
        $subjectId = null;
        if (! empty($given['principal'])) {
            $subjectId = $seed($given['principal']);
        }
        foreach (($given['existing'] ?? []) as $row) {
            $id = $seed($row);
            if ($subjectId === null) {
                $subjectId = $id;
            }
        }
        $entries = [];
        $entriesObj = isset($givenObj->entries) && is_array($givenObj->entries) ? $givenObj->entries : [];
        foreach ($entriesObj as $rowObj) {
            $src = BridgeCommon::mapOf(BridgeCommon::assocify(BridgeCommon::fromObjectForm($rowObj)));
            $e = ['diffs' => null, 'scope' => null, 'ip' => null, 'user_agent' => null];
            foreach ($src as $k => $v) {
                $e[$k] = $v;
            }
            $entries[$e['id']] = $e;
        }
        $hw = 0;
        foreach ($entries as $e) {
            if (BridgeCommon::num($e['id']) > $hw) {
                $hw = (int) BridgeCommon::num($e['id']);
            }
        }
        $this->world = [
            'principals' => $principals,
            'entries' => $entries,
            'subject_id' => $subjectId,
            'hw' => $hw,
        ];
        $this->world = ($this->persist)($this->world);

        $usersObs = [];
        $auditObs = [];
        $listResults = [];

        $steps = $given['steps'] ?? [];
        $stepsObj = isset($givenObj->steps) && is_array($givenObj->steps) ? $givenObj->steps : [];
        foreach ($steps as $i => $step) {
            $stepObj = $stepsObj[$i] ?? new stdClass;
            $now = $clock->step($step);
            $sl = $step['slice'] ?? null;
            $op = $step['op'] ?? null;
            if ($sl === 'users' && $op === 'transition') {
                $sid = $this->world['subject_id'];
                $row = $this->world['principals'][$sid];
                $actor = $step['actor'] ?? null;
                $fail = function (string $key, array $err) use (&$usersObs, &$auditObs): void {
                    $usersObs[$key] = ['changed' => false, 'error' => $err];
                    $auditObs['entries_after_failed_attempt'] = count($this->world['entries']);
                };
                if (! BridgeCommon::actorResolves($actor, $this->world['principals'])) {
                    $fail('unresolvable_attempt', BridgeCommon::envelope('actor.unresolvable', 'unauthenticated', "The operation's actor cannot be resolved."));
                    $this->world = ($this->persist)($this->world);

                    continue;
                }
                if (($row['deleted_at'] ?? null) !== null) {
                    $fail('deleted_attempt', BridgeCommon::conflict('users.deleted_row', 'That principal is deleted; restore it first.'));
                    $this->world = ($this->persist)($this->world);

                    continue;
                }
                $to = $step['to'] ?? null;
                $expRev = $step['expectedRevision'] ?? null;
                if ($expRev !== null && ! BridgeCommon::validExpectedRevision($expRev)) {
                    $fail('invalid_attempt', BridgeCommon::validation('users.invalid_input', 'The expected revision must be an integer.'));
                    $this->world = ($this->persist)($this->world);

                    continue;
                }
                if ($expRev !== null && $expRev !== ($row['revision'] ?? null)) {
                    $fail('stale_attempt', BridgeCommon::conflict('users.stale_revision', 'The principal has changed; re-read and retry.'));
                    $this->world = ($this->persist)($this->world);

                    continue;
                }
                if (! in_array(($row['status'] ?? '').'>'.$to, self::LEGAL_TRANSITIONS, true)) {
                    $fail('illegal_attempt', BridgeCommon::conflict('users.illegal_transition', 'That lifecycle transition is not permitted.'));
                    $this->world = ($this->persist)($this->world);

                    continue;
                }
                $frm = $row['status'] ?? null;
                $row['status'] = $to;
                $row['revision'] = (int) BridgeCommon::num($row['revision'] ?? 0) + 1;
                $row['status_actor'] = $actor;
                $row['status_changed_at'] = $now;
                $row['updated_at'] = $now;
                $row['updated_by'] = $actor;
                if ($to === 'active' && ($row['activated_at'] ?? null) === null) {
                    $row['activated_at'] = $now;
                }
                if ($to === 'anonymised') {
                    $row['anonymised_at'] = $now;
                    $row['identity_key'] = 'anon:'.$row['id'];
                }
                $this->world['principals'][$sid] = $row;
                $this->world['hw']++;
                $hwNow = $this->world['hw'];
                $e = [
                    'id' => $hwNow,
                    'action' => $step['audit_action'] ?? null,
                    'actor' => $actor,
                    'at' => $now,
                    'diffs' => ['status' => ['from' => $frm, 'to' => $to]],
                    'entity_id' => (string) $row['id'],
                    'entity_kind' => 'users.principal',
                    'scope' => null,
                    'ip' => null,
                    'user_agent' => null,
                ];
                $this->world['entries'][$hwNow] = $e;
                $usersObs['principal'] = $row;
                $auditObs['entry'] = $e;
            } elseif ($sl === 'audit' && $op === 'listEntries') {
                $scope = $step['in_scope'] ?? null;
                $filt = $step['filter'] ?? [];
                $filtIsObj = ! property_exists($stepObj, 'filter') || $stepObj->filter instanceof stdClass;
                if (! $filtIsObj || ! is_array($filt)) {
                    $auditObs['error'] = BridgeCommon::validation('audit.invalid_input', 'That filter is not valid for this list.');
                    $this->world = ($this->persist)($this->world);

                    continue;
                }
                $declared = ['actor', 'action', 'entity_kind', 'entity_id', 'at'];
                $bad = false;
                foreach (array_keys($filt) as $fk) {
                    if (! in_array($fk, $declared, true)) {
                        $bad = true;
                        break;
                    }
                }
                if ($bad) {
                    $auditObs['error'] = BridgeCommon::validation('audit.undeclared_filter', 'That filter field is not declared for this list.');
                    $this->world = ($this->persist)($this->world);

                    continue;
                }
                $rows = [];
                foreach ($this->world['entries'] as $e) {
                    if (($e['scope'] ?? null) === $scope) {
                        $rows[] = $e;
                    }
                }
                foreach ($filt as $fk => $fv) {
                    if ($fk === 'at' && is_array($fv)) {
                        $rows = array_values(array_filter($rows, function ($e) use ($fv) {
                            $from = $fv['from'] ?? null;
                            $to = $fv['to'] ?? null;

                            return ($from === null || BridgeCommon::num($e['at']) >= BridgeCommon::num($from))
                                && ($to === null || BridgeCommon::num($e['at']) <= BridgeCommon::num($to));
                        }));
                    } else {
                        $rows = array_values(array_filter($rows, fn ($e) => ($e[$fk] ?? null) === $fv));
                    }
                }
                usort($rows, function ($a, $b) {
                    $c = BridgeCommon::num($a['at']) <=> BridgeCommon::num($b['at']);

                    return $c !== 0 ? $c : (BridgeCommon::num($a['id']) <=> BridgeCommon::num($b['id']));
                });
                $total = count($rows);
                $page = (int) BridgeCommon::num($step['page'] ?? 1);
                $size = min((int) BridgeCommon::num($step['pageSize'] ?? 100), 100);
                $ids = array_map(fn ($e) => $e['id'], array_slice($rows, ($page - 1) * $size, $size));
                $auditObs['page_'.$page] = $ids;
                $auditObs['reported_total'] = $total;
                $listResults[] = ['ids' => $ids, 'total' => $total];
                $auditObs['list_results'] = $listResults;
            } else {
                throw new \RuntimeException('unsupported cross-slice step: '.json_encode($step));
            }
            $this->world = ($this->persist)($this->world);
        }

        $auditObs['entries_total'] = count($this->world['entries']);

        return ['users' => $usersObs, 'audit' => $auditObs];
    }
}
