<?php

/**
 * AuditBridge — the Audit slice of the LaraSlice conformance
 * bridge: a faithful PHP port of run_audit in the standard's
 * reference runtime (reference_runtime.py), including the
 * P-ERASURE (§7.12) procedure and the keyed hash chain
 * (E10–E12). Entries live in the bridge_entries SQL table;
 * the erasure/chain side state lives in the meta store.
 * Entry diffs are carried in object form (JObj) so a {}
 * payload stays distinct from [] through SQL storage, chain
 * commitments and snapshots — the distinction the chain
 * recomputation at verifyChain depends on.
 */

declare(strict_types=1);

namespace LaraSlice\Bridge;

use stdClass;

final class AuditBridge
{
    /** @var array<string, mixed> */
    private array $world;

    private $persist;

    private array $given = [];

    private bool $hasDomainRows = false;

    public function run(array $vector, stdClass $vectorObj, callable $persist): array
    {
        $this->persist = $persist;
        $given = $vector['given'] ?? [];
        $this->given = is_array($given) ? $given : [];
        $givenObj = $vectorObj->given ?? new stdClass;
        $clock = new BridgeClock($this->given);
        $this->hasDomainRows = property_exists($givenObj, 'domain_rows') && $givenObj->domain_rows !== null;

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
        $principals = [];
        foreach (($this->given['principals'] ?? []) as $row) {
            $principals[$row['id']] = $row;
        }
        if (! empty($this->given['principal'])) {
            $principals[$this->given['principal']['id']] = $this->given['principal'];
        }
        $domainRows = [];
        foreach (($this->given['domain_rows'] ?? []) as $row) {
            $domainRows[$row['id']] = $row;
        }
        $this->world = [
            'entries' => $entries,
            'principals' => $principals,
            'holds' => array_values($this->given['legal_holds'] ?? []),
            'domain_rows' => $domainRows,
            'subject_keys' => array_values($this->given['subject_keys'] ?? []),
            'erased' => [],
            'chain_links' => [],
            'chain_commitments' => [],
            'chain_tip' => null,
            'hw' => 0,
        ];
        foreach ($entries as $e) {
            if (BridgeCommon::num($e['id']) > $this->world['hw']) {
                $this->world['hw'] = (int) BridgeCommon::num($e['id']);
            }
        }
        // Chained-trail ingress: commitments and links for the
        // seeded entries, in id order.
        $seedIds = array_keys($entries);
        sort($seedIds);
        foreach ($seedIds as $eid) {
            $this->chainAppend($this->world['entries'][$eid]);
        }
        $this->world = ($this->persist)($this->world);

        $result = [];
        $listRuns = [];
        $listResults = [];
        $recorded = [];
        $erasureAttempts = [];
        $validationResults = [];

        $steps = $this->given['steps'] ?? [];
        $stepsObj = isset($givenObj->steps) && is_array($givenObj->steps) ? $givenObj->steps : [];
        foreach ($steps as $si => $step) {
            $stepObj = $stepsObj[$si] ?? new stdClass;
            $now = $clock->step($step);
            $op = $step['op'] ?? null;
            if ($op === 'recordAction') {
                if (! BridgeCommon::validActorForm($step['actor'] ?? null)) {
                    $err = BridgeCommon::envelope('actor.unresolvable', 'unauthenticated', "The operation's actor cannot be resolved.");
                    $result['record_attempt'] = ['error' => $err];
                    if (! array_key_exists('error', $result)) {
                        $result['error'] = $err;
                    }
                    $this->world = ($this->persist)($this->world);

                    continue;
                }
                $this->world['hw']++;
                $eid = $this->world['hw'];
                $excluded = $this->given['excluded_fields'] ?? [];
                $rawChanges = $step['changes'] ?? null;
                $diffs = null;
                if ($rawChanges !== null) {
                    $changesMap = property_exists($stepObj, 'changes')
                        ? BridgeCommon::mapOf(BridgeCommon::assocify(BridgeCommon::fromObjectForm($stepObj->changes)))
                        : [];
                    $kept = [];
                    foreach ($changesMap as $k => $v) {
                        if (! in_array($k, $excluded, true)) {
                            $kept[$k] = $v;
                        }
                    }
                    $pruned = [];
                    foreach ($kept as $k => $v) {
                        $vMap = BridgeCommon::mapOf($v);
                        if (BridgeCommon::isObjLike($v)
                            && array_key_exists('from', $vMap) && array_key_exists('to', $vMap)
                            && BridgeCommon::deepEqual($vMap['from'], $vMap['to'])) {
                            continue;
                        }
                        $pruned[$k] = $v;
                    }
                    // An empty change set stays an empty
                    // OBJECT ({}), never a list.
                    $diffs = $pruned === [] ? new JObj([]) : $pruned;
                }
                $e = [
                    'id' => $eid,
                    'action' => $step['action'] ?? null,
                    'actor' => $step['actor'] ?? null,
                    'at' => $now,
                    'diffs' => $diffs,
                    'entity_id' => $step['entity_id'] ?? null,
                    'entity_kind' => $step['entity_kind'] ?? null,
                    'scope' => $step['scope'] ?? null,
                    'ip' => $step['ip'] ?? null,
                    'user_agent' => $step['user_agent'] ?? null,
                ];
                $this->world['entries'][$eid] = $e;
                $this->chainAppend($e);
                $recorded[] = $e;
                $result['entry'] = $e;
                if ($diffs === null) {
                    $result['diff_keys'] = [];
                } else {
                    $keys = array_keys(BridgeCommon::mapOf($diffs));
                    sort($keys, SORT_STRING);
                    $result['diff_keys'] = $keys;
                }
            } elseif ($op === 'updateEntry' || $op === 'deleteEntry') {
                $err = BridgeCommon::conflict('audit.append_only', 'Audit entries cannot be changed or removed.');
                $result[$op === 'updateEntry' ? 'update_attempt' : 'delete_attempt'] = ['error' => $err];
            } elseif ($op === 'prune') {
                $this->doPrune($step, $now, $result);
            } elseif ($op === 'listEntries') {
                $this->doList($step, $stepObj, $result, $listRuns, $listResults);
            } elseif ($op === 'eraseSubject') {
                $this->doErase($step, $now, $result, $erasureAttempts);
            } elseif ($op === 'placeHold') {
                $this->world['holds'][] = ['id' => $step['id'] ?? null, 'subject' => $step['subject'] ?? null, 'released' => false];
                $result['hold_placed'] = ['id' => $step['id'] ?? null, 'subject' => $step['subject'] ?? null];
            } elseif ($op === 'releaseHold') {
                foreach ($this->world['holds'] as $hi => $h) {
                    if (($step['id'] ?? null) !== null) {
                        if (($h['id'] ?? null) === $step['id']) {
                            $this->world['holds'][$hi]['released'] = true;
                        }
                    } elseif (($h['subject'] ?? null) === ($step['subject'] ?? null)) {
                        $this->world['holds'][$hi]['released'] = true;
                    }
                }
                $result['hold_released'] = true;
            } elseif ($op === 'verifyChain') {
                $result['chain_verification'] = $this->doVerifyChain($step, $result);
            } elseif ($op === 'validateDeclaration') {
                $vres = $this->doValidate($step);
                $validationResults[] = $vres;
                $result['validation'] = $vres;
                $result['validation_results'] = $validationResults;
            } else {
                throw new \RuntimeException('unknown audit op: '.json_encode($op));
            }
            $this->world = ($this->persist)($this->world);
        }

        $entriesNow = $this->world['entries'];
        $result['entries_total'] = count($entriesNow);
        $sortedIds = array_keys($entriesNow);
        sort($sortedIds);
        $snapshot = [];
        foreach ($sortedIds as $eid) {
            $snapshot[] = $entriesNow[$eid];
        }
        $result['entries_snapshot'] = $snapshot;
        if ($erasureAttempts !== []) {
            $result['erasure_attempts'] = $erasureAttempts;
        }
        if ($recorded !== []) {
            $result['entry'] = $recorded[count($recorded) - 1];
        }
        if ($entriesNow !== [] && ! empty($this->given['entries'])) {
            $firstId = $this->given['entries'][0]['id'] ?? null;
            if ($firstId !== null && isset($entriesNow[$firstId])) {
                $result['after_attempts'] = $entriesNow[$firstId];
            }
        }
        $result['principal_rows_created'] = 0;
        if (count($listRuns) >= 2) {
            [$firstStep, $firstIds] = $listRuns[0];
            [$lastStep, $lastIds] = $listRuns[count($listRuns) - 1];
            $result['second_run_identical'] =
                (($firstStep['page'] ?? null) === ($lastStep['page'] ?? null)) ? $firstIds === $lastIds : false;
        }

        return $result;
    }

    private function chainAppend(array $entry): void
    {
        if (! (($this->given['chained_trail'] ?? false) && ($this->given['chain_mode'] ?? null) === 'keyed')) {
            return;
        }
        $c = BridgeCommon::chainCommitment($entry);
        $link = BridgeCommon::chainLink($entry, $c, $this->world['chain_tip']);
        $this->world['chain_commitments'][$entry['id']] = $c;
        $this->world['chain_links'][$entry['id']] = $link;
        $this->world['chain_tip'] = $link;
    }

    /** @return array{0: bool, 1: bool} [verifies, erasedVerifiable] */
    private function verifyChain(): array
    {
        $entries = $this->world['entries'];
        $links = $this->world['chain_links'];
        $commitments = $this->world['chain_commitments'];
        $prev = null;
        $verifies = true;
        $sortedIds = array_keys($entries);
        sort($sortedIds);
        foreach ($sortedIds as $eid) {
            if (! isset($links[$eid])) {
                $verifies = false;
                break;
            }
            if (BridgeCommon::chainLink($entries[$eid], $commitments[$eid], $prev) !== $links[$eid]) {
                $verifies = false;
                break;
            }
            $prev = $links[$eid];
        }
        if ($verifies) {
            foreach ($entries as $eid => $e) {
                $sid = BridgeCommon::entrySubject($e);
                if ($sid !== null && array_key_exists($sid, $this->world['erased'])) {
                    continue;
                }
                if (BridgeCommon::chainCommitment($e) !== ($commitments[$eid] ?? null)) {
                    $verifies = false;
                    break;
                }
            }
        }
        $verifiable = false;
        foreach (array_keys($this->world['erased']) as $sid) {
            if (! in_array($sid, $this->world['subject_keys'], true)) {
                continue;
            }
            $ok = true;
            foreach ($entries as $eid => $e) {
                if (BridgeCommon::entrySubject($e) === $sid
                    && BridgeCommon::chainCommitment($e) !== ($commitments[$eid] ?? null)) {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                $verifiable = true;
            }
        }

        return [$verifies, $verifiable];
    }

    private function doVerifyChain(array $step, array &$result): array
    {
        $mode = $step['mode'] ?? null;
        if ($mode === null || $mode === '') {
            $mode = $this->given['chain_mode'] ?? null;
        }
        if ($mode === 'payload') {
            $res = ['conformant' => false, 'failed_rule' => 'E10', 'status' => 'nonconformant'];
            if (($step['mode'] ?? null) !== null) {
                $result['payload_chain_assessment'] = $res;

                return $result['chain_verification'] ?? $res;
            }

            return $res;
        }
        if (($this->given['chained_trail'] ?? false) && ($this->given['chain_mode'] ?? null) === 'keyed') {
            [$verifies, $verifiable] = $this->verifyChain();

            return [
                'chain_verifies' => $verifies,
                'conformant' => $verifies,
                'erased_subject_commitments_verifiable' => $verifiable,
                'status' => $verifies ? 'verified' : 'failed',
            ];
        }
        $anyKey = false;
        foreach (array_keys($this->world['erased']) as $sid) {
            if (in_array($sid, $this->world['subject_keys'], true)) {
                $anyKey = true;
            }
        }

        return [
            'chain_verifies' => true,
            'conformant' => true,
            'erased_subject_commitments_verifiable' => $anyKey,
            'status' => 'verified',
        ];
    }

    private function doValidate(array $step): array
    {
        $decl = $step['declaration'] ?? [];
        $depends = $decl['depends_on'] ?? [];
        $triggers = BridgeCommon::pyBool($decl['declares_erasure'] ?? null)
            || in_array('users', is_array($depends) ? $depends : [], true);
        $posture = $decl['audit_posture'] ?? null;
        if ($triggers && ! BridgeCommon::pyBool($posture)) {
            return [
                'error' => BridgeCommon::validation('declaration.audit_posture_missing', 'The declaration must declare an audit posture.'),
                'valid' => false,
            ];
        }
        if ($posture !== null
            && (! BridgeCommon::pyBool(is_array($posture) ? ($posture['retention'] ?? null) : null)
                || ! BridgeCommon::pyBool(is_array($posture) ? ($posture['redaction_profile'] ?? null) : null))) {
            return [
                'error' => BridgeCommon::validation('declaration.audit_posture_incomplete', 'The audit posture must name a retention period and a redaction profile.'),
                'valid' => false,
            ];
        }

        return ['valid' => true];
    }

    private function doList(array $step, stdClass $stepObj, array &$result, array &$listRuns, array &$listResults): void
    {
        $scope = $step['in_scope'] ?? null;
        $filt = $step['filter'] ?? [];
        // The oracle rejects a filter that is not a JSON object;
        // the object form decides (assoc decode collapses a
        // list filter and an object filter to similar arrays).
        $filtIsObj = ! property_exists($stepObj, 'filter') || $stepObj->filter instanceof stdClass;
        if (! $filtIsObj || ! is_array($filt)) {
            $result['error'] = BridgeCommon::validation('audit.invalid_input', 'That filter is not valid for this list.');

            return;
        }
        $declared = ['actor', 'action', 'entity_kind', 'entity_id', 'at'];
        foreach (array_keys($filt) as $fk) {
            if (! in_array($fk, $declared, true)) {
                $result['error'] = BridgeCommon::validation('audit.undeclared_filter', 'That filter field is not declared for this list.');

                return;
            }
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
        $listRuns[] = [$step, $ids];
        $result['page_'.$page] = $ids;
        $result['reported_total'] = $total;
        $listResults[] = ['ids' => $ids, 'total' => $total];
        $result['list_results'] = $listResults;
    }

    private function doPrune(array $step, $now, array &$result): void
    {
        if (! BridgeCommon::validActorForm($step['actor'] ?? null)) {
            $result['error'] = BridgeCommon::envelope('actor.unresolvable', 'unauthenticated', "The operation's actor cannot be resolved.");

            return;
        }
        $named = $this->given['prune_actors'] ?? null;
        if ($named !== null && ! in_array($step['actor'], $named, true)) {
            $result['error'] = BridgeCommon::envelope('audit.prune_unauthorised', 'forbidden', 'That actor is not named for prune.');

            return;
        }
        $days = BridgeCommon::retentionDays($this->given['retention_declaration'] ?? null);
        if ($days === null) {
            $result['error'] = BridgeCommon::conflict('audit.retention_undeclared', 'Prune requires a declared retention period.');

            return;
        }
        $boundary = BridgeCommon::num($now) - $days * BridgeCommon::DAY_MS;
        if (is_int($now)) {
            $boundary = (int) $boundary;
        }
        $heldSubjects = [];
        foreach ($this->world['holds'] as $h) {
            if (empty($h['released'])) {
                $heldSubjects[] = $h['subject'] ?? null;
            }
        }
        $isHeld = function (array $entry) use ($heldSubjects): bool {
            foreach ($heldSubjects as $s) {
                if (($entry['actor'] ?? null) === 'principal:'.$s) {
                    return true;
                }
                if (($entry['entity_kind'] ?? null) === 'users.principal'
                    && ($entry['entity_id'] ?? null) === (is_scalar($s) ? (string) $s : null)) {
                    return true;
                }
            }

            return false;
        };
        $doomed = [];
        $skipped = [];
        foreach ($this->world['entries'] as $eid => $e) {
            if (BridgeCommon::num($e['at']) < $boundary) {
                if ($isHeld($e)) {
                    $skipped[] = $eid;
                } else {
                    $doomed[] = $eid;
                }
            }
        }
        foreach ($doomed as $eid) {
            unset($this->world['entries'][$eid]);
        }
        $this->world['hw']++;
        $eid = $this->world['hw'];
        $pe = [
            'id' => $eid,
            'action' => 'audit.prune',
            'actor' => $step['actor'],
            'at' => $now,
            'diffs' => ['boundary_at' => $boundary, 'removed' => count($doomed), 'skipped_held' => count($skipped)],
            'entity_id' => 'audit_log',
            'entity_kind' => 'audit_log',
            'scope' => null,
            'ip' => null,
            'user_agent' => null,
        ];
        $this->world['entries'][$eid] = $pe;
        $this->chainAppend($pe);
        $result['prune_entry'] = $pe;
        $sorted = $this->world['entries'];
        ksort($sorted);
        $remaining = [];
        foreach ($sorted as $e) {
            $at = $e['at'];
            if (is_float($at) && floor($at) === $at) {
                $at = (int) $at;   // the oracle formats with %d
            }
            $remaining[] = ($e['id'] === $eid) ? 'the prune entry itself' : 'recent entry (at '.$at.')';
        }
        $result['remaining'] = $remaining;
    }

    private function doErase(array $step, $now, array &$result, array &$erasureAttempts): void
    {
        $subject = $step['subject'] ?? null;
        $actor = $step['actor'] ?? null;
        $ref = 'principal:'.$subject;
        if ($subject !== null && array_key_exists($subject, $this->world['erased'])) {
            $prev = $this->world['erased'][$subject];
            $attempt = ['status' => 'already_erased', 'erasure_entry_id' => $prev['entry_id'], 'entries_redacted' => $prev['entries_redacted']];
            $erasureAttempts[] = $attempt;
            $result['erasure_result'] = $attempt;

            return;
        }
        if (! BridgeCommon::validActorForm($actor)) {
            $err = BridgeCommon::envelope('actor.unresolvable', 'unauthenticated', "The operation's actor cannot be resolved.");
            $attempt = ['status' => 'rejected', 'error' => $err];
            $erasureAttempts[] = $attempt;
            $result['erasure_result'] = $attempt;
            if (! array_key_exists('error', $result)) {
                $result['error'] = $err;
            }

            return;
        }
        $prow = $subject !== null ? ($this->world['principals'][$subject] ?? null) : null;
        if ($prow === null || ! in_array($prow['status'] ?? null, ['anonymised', 'purged'], true)) {
            $err = BridgeCommon::conflict('audit.erasure_precondition', 'Erasure requires an anonymised or purged principal.');
            $attempt = ['status' => 'rejected', 'error' => $err];
            $erasureAttempts[] = $attempt;
            $result['erasure_result'] = $attempt;
            if (! array_key_exists('error', $result)) {
                $result['error'] = $err;
            }

            return;
        }
        $hold = null;
        foreach ($this->world['holds'] as $h) {
            if (($h['subject'] ?? null) === $subject && empty($h['released'])) {
                $hold = $h;
                break;
            }
        }
        if ($hold !== null) {
            $err = BridgeCommon::conflict('audit.erasure_held', 'A legal hold covering the subject is in force.');
            $this->world['hw']++;
            $hw = $this->world['hw'];
            $re = [
                'id' => $hw,
                'action' => 'audit.erasure_refused',
                'actor' => $actor,
                'at' => $now,
                'diffs' => ['hold' => $hold['id'] ?? null, 'subject_tombstone' => 'tombstone:principal'],
                'entity_id' => 'audit_log',
                'entity_kind' => 'audit_log',
                'scope' => null,
                'ip' => null,
                'user_agent' => null,
            ];
            $this->world['entries'][$hw] = $re;
            $this->chainAppend($re);
            $result['refusal_entry'] = $re;
            $attempt = ['status' => 'refused', 'error' => $err, 'refusal_entry_id' => $hw];
            $erasureAttempts[] = $attempt;
            $result['erasure_result'] = $attempt;
            if (! array_key_exists('error', $result)) {
                $result['error'] = $err;
            }

            return;
        }
        // Destruction and tombstoning.
        $changed = 0;
        foreach ($this->world['entries'] as $eid => $e) {
            $touched = false;
            $diffsNow = $e['diffs'] ?? null;
            if (($e['entity_kind'] ?? null) === 'users.principal'
                && ($e['entity_id'] ?? null) === (is_scalar($subject) ? (string) $subject : null)
                && (is_array($diffsNow) || $diffsNow instanceof JObj)
                && BridgeCommon::mapOf($diffsNow) !== []) {
                $newMap = [];
                foreach (BridgeCommon::mapOf($diffsNow) as $fk => $fv) {
                    $fvMap = BridgeCommon::mapOf($fv);
                    if (BridgeCommon::isObjLike($fv)
                        && (array_key_exists('from', $fvMap) || array_key_exists('to', $fvMap))) {
                        $nv = $fvMap;
                        if (array_key_exists('from', $nv)) {
                            $nv['from'] = ['$tombstone' => true];
                        }
                        if (array_key_exists('to', $nv)) {
                            $nv['to'] = ['$tombstone' => true];
                        }
                        $newMap[$fk] = $nv;
                    } else {
                        $newMap[$fk] = $fv;
                    }
                }
                if (BridgeCommon::canonJson($newMap) !== BridgeCommon::canonJson($diffsNow)) {
                    $e['diffs'] = $newMap;
                    $touched = true;
                }
            }
            if (($e['actor'] ?? null) === $ref) {
                if (($e['ip'] ?? null) !== null) {
                    $e['ip'] = null;
                    $touched = true;
                }
                if (($e['user_agent'] ?? null) !== null) {
                    $e['user_agent'] = null;
                    $touched = true;
                }
                $e['actor'] = 'tombstone:principal';
                $touched = true;
            }
            if ($touched) {
                $this->world['entries'][$eid] = $e;
                $changed++;
            }
        }
        $keyDestroyed = false;
        if (($this->given['chained_trail'] ?? false) && in_array($subject, $this->world['subject_keys'], true)) {
            $this->world['subject_keys'] = array_values(array_filter(
                $this->world['subject_keys'],
                fn ($s) => $s !== $subject
            ));
            $keyDestroyed = true;
        }
        $annex = $this->given['erasure_annex'] ?? [];
        $rowsDeleted = 0;
        $rowsAnonymised = 0;
        $domainIds = array_keys($this->world['domain_rows']);
        sort($domainIds);
        foreach ($domainIds as $rid) {
            $row = $this->world['domain_rows'][$rid];
            $decl = is_array($annex) ? ($annex[$row['kind'] ?? ''] ?? null) : null;
            if ($decl === null) {
                continue;
            }
            $linkage = $decl['linkage'] ?? 'owner';
            if (($row[$linkage] ?? null) !== $subject) {
                continue;
            }
            if (($decl['treatment'] ?? null) === 'delete-row') {
                unset($this->world['domain_rows'][$rid]);
                $rowsDeleted++;
            } elseif (($decl['treatment'] ?? null) === 'anonymise-row') {
                foreach (($decl['anonymise_fields'] ?? []) as $f) {
                    if (array_key_exists($f, $row)) {
                        $row[$f] = ['$tombstone' => true];
                    }
                }
                $this->world['domain_rows'][$rid] = $row;
                $rowsAnonymised++;
            }
        }
        if ($this->hasDomainRows) {
            $sortedDomain = $this->world['domain_rows'];
            ksort($sortedDomain);
            $result['domain_rows'] = array_values($sortedDomain);
        }
        $eeDiffs = [
            'entries_redacted' => $changed,
            'key_destroyed' => $keyDestroyed,
            'subject_tombstone' => 'tombstone:principal',
        ];
        if ($this->hasDomainRows) {
            $eeDiffs['domain_rows_deleted'] = $rowsDeleted;
            $eeDiffs['domain_rows_anonymised'] = $rowsAnonymised;
        }
        $this->world['hw']++;
        $hw = $this->world['hw'];
        $ee = [
            'id' => $hw,
            'action' => 'audit.erasure',
            'actor' => $actor,
            'at' => $now,
            'diffs' => $eeDiffs,
            'entity_id' => 'audit_log',
            'entity_kind' => 'audit_log',
            'scope' => null,
            'ip' => null,
            'user_agent' => null,
        ];
        $this->world['entries'][$hw] = $ee;
        $this->chainAppend($ee);
        $this->world['erased'][$subject] = ['entry_id' => $hw, 'entries_redacted' => $changed];
        $result['erasure_entry'] = $ee;
        $attempt = ['status' => 'erased', 'erasure_entry_id' => $hw, 'entries_redacted' => $changed, 'key_destroyed' => $keyDestroyed];
        if ($this->hasDomainRows) {
            $attempt['domain_rows_deleted'] = $rowsDeleted;
            $attempt['domain_rows_anonymised'] = $rowsAnonymised;
        }
        $erasureAttempts[] = $attempt;
        $result['erasure_result'] = $attempt;
    }
}
