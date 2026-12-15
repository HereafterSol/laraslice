<?php

/**
 * BrownfieldBridge — the Brownfield profile of the LaraSlice
 * conformance bridge: a faithful PHP port of run_brownfield
 * in the standard's reference runtime (reference_runtime.py).
 * P-BROWNFIELD: legacy identifiers preserved by mapping,
 * never by re-keying (B1–B6); imported verifiers quarantined
 * verify-only and upgraded at login (B7–B11); imported audit
 * history marked, append-only, never merged into a local
 * integrity structure (B12–B15). Principals persist in
 * bridge_principals, credentials in bridge_credentials,
 * imported entries in bridge_entries; mappings, findings and
 * sessions ride in the meta store.
 */

declare(strict_types=1);

namespace LaraSlice\Bridge;

use stdClass;

final class BrownfieldBridge
{
    /** @var array<string, mixed> */
    private array $world;

    private $persist;

    private array $sources = [];

    private array $floorDecl = [];

    public function run(array $vector, stdClass $vectorObj, callable $persist): array
    {
        $this->persist = $persist;
        $given = $vector['given'] ?? [];
        $givenObj = $vectorObj->given ?? new stdClass;
        $clock = new BridgeClock(is_array($given) ? $given : []);
        $this->sources = [];
        foreach (($given['sources'] ?? []) as $s) {
            $this->sources[$s['name']] = $s;
        }
        $this->floorDecl = $given['hash_floor'] ?? [];

        $principals = [];
        $seed = function (array $row) use (&$principals): int {
            $r = ['status' => 'active', 'revision' => 1, 'created_at' => null, 'created_by' => null];
            foreach ($row as $k => $v) {
                $r[$k] = $v;
            }
            $principals[$r['id']] = $r;

            return (int) BridgeCommon::num($r['id']);
        };
        if (! empty($given['principal'])) {
            $seed($given['principal']);
        }
        foreach (($given['principals'] ?? []) as $row) {
            $seed($row);
        }
        $auditEntries = [];
        $entriesObj = isset($givenObj->audit_entries) && is_array($givenObj->audit_entries) ? $givenObj->audit_entries : [];
        foreach ($entriesObj as $rowObj) {
            $row = BridgeCommon::mapOf(BridgeCommon::assocify(BridgeCommon::fromObjectForm($rowObj)));
            $auditEntries[$row['id']] = $row;
        }
        $auditHw = 0;
        foreach ($auditEntries as $e) {
            if (BridgeCommon::num($e['id']) > $auditHw) {
                $auditHw = (int) BridgeCommon::num($e['id']);
            }
        }
        $this->world = [
            'principals' => $principals,
            'credentials' => [],
            'audit_entries' => $auditEntries,
            'mappings' => [],            // list of {source, external_id, local_id}
            'findings' => [],
            'sessions' => [],
            'imported_audit_keys' => [], // list of json([source, external_id])
            'audit_hw' => $auditHw,
        ];
        $this->world = ($this->persist)($this->world);

        $result = [];
        $importReports = [];
        $loginResults = [];
        $firstError = null;
        $noteError = function (array $err) use (&$firstError): void {
            if ($firstError === null) {
                $firstError = $err;
            }
        };

        $steps = $given['steps'] ?? [];
        $stepsObj = isset($givenObj->steps) && is_array($givenObj->steps) ? $givenObj->steps : [];
        foreach ($steps as $i => $step) {
            $stepObj = $stepsObj[$i] ?? new stdClass;
            $now = $clock->step($step);
            $op = $step['op'] ?? null;
            if ($op === 'importBatch') {
                $this->doImport($step, $stepObj, $now, $result, $importReports, $noteError);
            } elseif ($op === 'login') {
                $this->doLogin($step, $stepObj, $now, $result, $loginResults, $noteError);
            } elseif ($op === 'recover') {
                $this->doRecover($step, $result);
            } elseif ($op === 'listEntries') {
                $sorted = $this->world['audit_entries'];
                ksort($sorted);
                $result['listed_entries'] = array_values($sorted);
            } elseif ($op === 'updateEntry') {
                $result['update_attempt'] = ['error' => BridgeCommon::conflict('audit.append_only', 'Audit entries cannot be changed or removed.')];
            } else {
                throw new \RuntimeException('unknown brownfield op: '.json_encode($op));
            }
            $this->world = ($this->persist)($this->world);
        }

        if ($firstError !== null) {
            $result['error'] = $firstError;
        }
        $sortedPrincipals = $this->world['principals'];
        ksort($sortedPrincipals);
        $result['principals'] = array_values($sortedPrincipals);
        $result['principals_total'] = count($sortedPrincipals);
        $mappings = $this->world['mappings'];
        usort($mappings, fn ($a, $b) => BridgeCommon::num($a['local_id']) <=> BridgeCommon::num($b['local_id']));
        $result['mappings'] = $mappings;
        $result['credentials'] = $this->credSnapshots();
        if (count($this->world['credentials']) === 1) {
            $result['credential'] = $this->credSnapshots()[0];
        }
        $result['open_findings'] = $this->world['findings'];
        $sortedEntries = $this->world['audit_entries'];
        ksort($sortedEntries);
        $result['audit_entries'] = array_values($sortedEntries);
        $result['entries_total'] = count($sortedEntries);
        $result['sessions_total'] = count($this->world['sessions']);
        $used = false;
        foreach ($this->world['mappings'] as $m) {
            foreach ($this->world['principals'] as $p) {
                if (self::pyStrOf($p['id'] ?? null) === self::pyStrOf($m['external_id'])
                    || ($p['identity_key'] ?? null) === $m['external_id']) {
                    $used = true;
                }
            }
        }
        $result['external_id_used_as_local_id'] = $used;

        return $result;
    }

    private function credPublic(array $cred): array
    {
        $params = $cred['verifier_params'] ?? null;

        return [
            'quarantined' => $cred['quarantined'],
            'source' => $cred['source'] ?? null,
            'user_id' => $cred['user_id'],
            'verifier_alg' => $cred['verifier_alg'],
            // As in AuthBridge: an empty params object stays an
            // object in the public view.
            'verifier_params' => $params === [] ? new JObj([]) : $params,
        ];
    }

    private function credSnapshots(): array
    {
        $creds = $this->world['credentials'];
        ksort($creds);
        $out = [];
        foreach ($creds as $cred) {
            $out[] = $this->credPublic($cred);
        }

        return $out;
    }

    private function mappingKey($source, $ext): string
    {
        return json_encode([$source, $ext]);
    }

    private function findMapping($source, $ext): ?int
    {
        foreach ($this->world['mappings'] as $m) {
            if ($m['source'] === $source
                && BridgeCommon::canonJson($m['external_id']) === BridgeCommon::canonJson($ext)) {
                return (int) BridgeCommon::num($m['local_id']);
            }
        }

        return null;
    }

    private function doImport(array $step, stdClass $stepObj, $now, array &$result, array &$importReports, callable $noteError): void
    {
        $srcName = $step['source'] ?? null;
        $src = $srcName !== null ? ($this->sources[$srcName] ?? null) : null;
        $report = [
            'already_imported' => 0,
            'audit_already_imported' => 0,
            'audit_imported' => 0,
            'imported' => 0,
            'refused_verifiers' => 0,
            'rejected_rows' => 0,
            'source' => $srcName,
        ];
        if ($src === null) {
            $err = BridgeCommon::conflict('brownfield.undeclared_source', 'That import source is not declared.');
            $noteError($err);
            $report['error'] = $err;
            $importReports[] = $report;
            $result['import_report'] = $report;
            $result['import_reports'] = $importReports;

            return;
        }
        $accepted = $this->floorDecl['accepted'] ?? [];
        $minimums = $this->floorDecl['minimums'] ?? [];
        $rowsObj = isset($stepObj->rows) && is_array($stepObj->rows) ? $stepObj->rows : [];
        foreach (($step['rows'] ?? []) as $ri => $row) {
            $rowObj = $rowsObj[$ri] ?? new stdClass;
            $ext = $row['external_id'] ?? null;
            if ($this->findMapping($srcName, $ext) !== null) {
                $report['already_imported']++;

                continue;
            }
            $key = BridgeCommon::norm($row['identity_key'] ?? null);
            $dup = false;
            foreach ($this->world['principals'] as $p) {
                if (($p['identity_key'] ?? null) === $key && ($p['status'] ?? null) !== 'purged') {
                    $dup = true;
                    break;
                }
            }
            if ($dup) {
                $noteError(BridgeCommon::conflict('users.duplicate_identity', 'A principal with this identity already exists.'));
                $report['rejected_rows']++;

                continue;
            }
            $pid = BridgeCommon::nextId(array_values($this->world['principals']));
            $srcStatus = $row['source_status'] ?? null;
            if ($srcStatus !== null) {
                $status = ['good_standing' => 'active', 'disabled' => 'suspended'][$srcStatus] ?? 'active';
            } else {
                $status = $row['status'] ?? 'active';
            }
            $prow = [
                'created_at' => $now,
                'created_by' => 'system:import',
                'id' => $pid,
                'identity_key' => $key,
                'revision' => 1,
                'status' => $status,
            ];
            if (($row['legacy_created_at'] ?? null) !== null) {
                $prow['legacy_data'] = ['created_at' => $row['legacy_created_at']];
            }
            $this->world['principals'][$pid] = $prow;
            $this->world['mappings'][] = ['source' => $srcName, 'external_id' => $ext, 'local_id' => $pid];
            $report['imported']++;
            $credIn = $row['credential'] ?? null;
            if (BridgeCommon::pyBool($credIn)) {
                $credObj = isset($rowObj->credential)
                    ? BridgeCommon::assocify(BridgeCommon::fromObjectForm($rowObj->credential))
                    : null;
                $credMap = BridgeCommon::mapOf($credObj ?? (is_array($credIn) ? $credIn : []));
                $alg = $credMap['verifier_alg'] ?? null;
                $params = $credMap['verifier_params'] ?? new JObj([]);
                $cred = [
                    'failed_attempts' => 0,
                    'secret' => $credMap['secret'] ?? null,
                    'source' => $srcName,
                    'user_id' => $pid,
                    'verifier_alg' => $alg,
                    'verifier_params' => $params,
                ];
                if (in_array($alg, $accepted, true) && self::meetsFloor($alg, $params, $minimums)) {
                    $cred['quarantined'] = false;
                    $this->world['credentials'][$pid] = $cred;
                } elseif (in_array($alg, $src['accept_list'] ?? [], true)) {
                    $cred['quarantined'] = true;
                    $this->world['credentials'][$pid] = $cred;
                    $this->world['findings'][] = ['kind' => 'quarantined_verifier', 'source' => $srcName, 'user_id' => $pid];
                } else {
                    $report['refused_verifiers']++;
                }
            }
        }
        $aRowsObj = isset($stepObj->audit_entries) && is_array($stepObj->audit_entries) ? $stepObj->audit_entries : [];
        foreach (($step['audit_entries'] ?? []) as $ai => $arow) {
            $ext = $arow['external_id'] ?? ($arow['id'] ?? null);
            $ikey = $this->mappingKey($srcName, $ext);
            if (in_array($ikey, $this->world['imported_audit_keys'], true)) {
                $report['audit_already_imported']++;

                continue;
            }
            $this->world['imported_audit_keys'][] = $ikey;
            $this->world['audit_hw']++;
            $aObj = $aRowsObj[$ai] ?? new stdClass;
            $e = BridgeCommon::mapOf(BridgeCommon::assocify(BridgeCommon::fromObjectForm($aObj)));
            unset($e['id'], $e['external_id']);
            $e['id'] = $this->world['audit_hw'];
            $e['external_id'] = $ext;
            $rawActor = $e['actor'] ?? null;
            if (is_string($rawActor) && ! str_starts_with($rawActor, 'legacy:'.$srcName.':')) {
                $e['actor'] = 'legacy:'.$srcName.':'.$rawActor;
            }
            $e['origin'] = $src['audit_marker'] ?? 'import';
            $e['source'] = $srcName;
            $this->world['audit_entries'][$this->world['audit_hw']] = $e;
            $report['audit_imported']++;
        }
        $importReports[] = $report;
        $result['import_report'] = $report;
        $result['import_reports'] = $importReports;
        $result['post_import'] = [
            'credentials' => $this->credSnapshots(),
            'open_findings' => $this->world['findings'],
        ];
    }

    private function doLogin(array $step, stdClass $stepObj, $now, array &$result, array &$loginResults, callable $noteError): void
    {
        $verificationFailed = BridgeCommon::envelope('auth.verification_failed', 'unauthenticated', 'Verification failed.');
        $inpPresent = property_exists($stepObj, 'input');
        $inpIsObj = ! $inpPresent || $stepObj->input instanceof stdClass;
        if (! $inpIsObj) {
            $err = BridgeCommon::validation('brownfield.invalid_input', 'The request body must be a JSON object.');
            $noteError($err);
            $lres = ['error' => $err];
            $loginResults[] = $lres;
            $result['login_result'] = $lres;
            $result['login_results'] = $loginResults;

            return;
        }
        $inp = $inpPresent ? ($step['input'] ?? []) : [];
        $target = null;
        foreach ($this->world['principals'] as $p) {
            if (($p['identity_key'] ?? null) === BridgeCommon::norm(is_array($inp) ? ($inp['identityKey'] ?? null) : null)) {
                $target = $p;
                break;
            }
        }
        $cred = $target !== null ? ($this->world['credentials'][$target['id']] ?? null) : null;
        $failed = false;
        $sunsetBlocked = false;
        if ($target === null || $cred === null || ($target['status'] ?? null) !== 'active') {
            $failed = true;
        } elseif (! empty($cred['quarantined'])) {
            $src = $this->sources[$cred['source'] ?? ''] ?? [];
            $sunset = is_array($src) ? ($src['sunset_ms'] ?? null) : null;
            if ($sunset !== null && BridgeCommon::num($now) >= BridgeCommon::num($sunset)) {
                $failed = true;
                $sunsetBlocked = true;
            } elseif (BridgeCommon::nfc(is_array($inp) ? ($inp['secret'] ?? null) : null) !== BridgeCommon::nfc($cred['secret'] ?? null)) {
                $cred['failed_attempts'] = (int) BridgeCommon::num($cred['failed_attempts'] ?? 0) + 1;
                $this->world['credentials'][$target['id']] = $cred;
                $failed = true;
            } else {
                $minimums = $this->floorDecl['minimums'] ?? [];
                $cred['verifier_params'] = $minimums[$cred['verifier_alg']] ?? [];
                $cred['quarantined'] = false;
                $this->world['credentials'][$target['id']] = $cred;
                $tid = $target['id'];
                $this->world['findings'] = array_values(array_filter(
                    $this->world['findings'],
                    fn ($f) => ! (($f['kind'] ?? null) === 'quarantined_verifier' && ($f['user_id'] ?? null) === $tid)
                ));
            }
        } elseif (BridgeCommon::nfc(is_array($inp) ? ($inp['secret'] ?? null) : null) !== BridgeCommon::nfc($cred['secret'] ?? null)) {
            $cred['failed_attempts'] = (int) BridgeCommon::num($cred['failed_attempts'] ?? 0) + 1;
            $this->world['credentials'][$target['id']] = $cred;
            $failed = true;
        }
        if ($failed) {
            $lres = ['error' => $verificationFailed];
            if ($sunsetBlocked) {
                $result['sunset_login_state'] = [
                    'credentials' => $this->credSnapshots(),
                    'sessions_total' => count($this->world['sessions']),
                ];
            }
        } else {
            $cred['failed_attempts'] = 0;
            $this->world['credentials'][$target['id']] = $cred;
            $sid = BridgeCommon::nextId(array_values($this->world['sessions']));
            $this->world['sessions'][$sid] = ['id' => $sid, 'issued_at' => $now, 'user_id' => $target['id']];
            $lres = ['session_id' => $sid, 'status' => 'success'];
        }
        $loginResults[] = $lres;
        $result['login_result'] = $lres;
        $result['login_results'] = $loginResults;
    }

    private function doRecover(array $step, array &$result): void
    {
        $verificationFailed = BridgeCommon::envelope('auth.verification_failed', 'unauthenticated', 'Verification failed.');
        $target = null;
        foreach ($this->world['principals'] as $p) {
            if (($p['identity_key'] ?? null) === BridgeCommon::norm($step['identityKey'] ?? null)) {
                $target = $p;
                break;
            }
        }
        if ($target === null) {
            $result['recovery_result'] = ['error' => $verificationFailed];

            return;
        }
        $rec = $this->floorDecl['recovery'] ?? [];
        $alg = $rec['alg'] ?? 'argon2id';
        $minimums = $this->floorDecl['minimums'] ?? [];
        $this->world['credentials'][$target['id']] = [
            'failed_attempts' => 0,
            'quarantined' => false,
            'secret' => $step['secret'] ?? null,
            'source' => null,
            'user_id' => $target['id'],
            'verifier_alg' => $alg,
            'verifier_params' => $minimums[$alg] ?? [],
        ];
        $tid = $target['id'];
        $this->world['findings'] = array_values(array_filter(
            $this->world['findings'],
            fn ($f) => ($f['user_id'] ?? null) !== $tid
        ));
        $result['recovery_result'] = ['status' => 'recovered', 'user_id' => $target['id']];
    }

    /** Component-wise dominance of the registry minimum. */
    private static function meetsFloor($alg, $params, array $minimums): bool
    {
        if ($alg === null || ! isset($minimums[$alg])) {
            return false;
        }
        $paramsMap = $params instanceof JObj ? $params->map : (is_array($params) ? $params : []);
        foreach ($minimums[$alg] as $k => $v) {
            if (BridgeCommon::num($paramsMap[$k] ?? 0) < BridgeCommon::num($v)) {
                return false;
            }
        }

        return true;
    }

    private static function pyStrOf($v): string
    {
        if (is_int($v)) {
            return (string) $v;
        }
        if (is_string($v)) {
            return $v;
        }
        if (is_float($v)) {
            return (string) (int) $v;
        }

        return '';
    }
}
