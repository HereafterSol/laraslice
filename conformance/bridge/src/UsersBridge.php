<?php

/**
 * UsersBridge — the Users slice of the LaraSlice conformance
 * bridge: a faithful PHP port of run_users in the standard's
 * reference runtime (reference_runtime.py), mirroring the
 * verified TypeScript port (suite-users.ts). State lives in a
 * plain array-shaped world; the caller-supplied persist()
 * writes it through to the SQL store and returns the world as
 * reloaded from the database, so every observation is computed
 * over what is actually persisted.
 */

declare(strict_types=1);

namespace LaraSlice\Bridge;

use stdClass;

final class UsersBridge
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

    private int $writes = 0;

    private ?array $firstError = null;

    private array $observations = [];

    private array $createResults = [];

    private array $listRuns = [];

    private array $cursorPages = [];

    private ?int $estimateTotal = null;

    /**
     * @param  array  $vector  the vector, assoc-decoded
     * @param  stdClass  $vectorObj  the same vector, object-decoded
     *                               (the object form decides object-vs-array checks,
     *                               which the assoc decode collapses)
     * @param  callable  $persist  function (array $world): array —
     *                             write-through + reload
     */
    public function run(array $vector, stdClass $vectorObj, callable $persist): array
    {
        $this->persist = $persist;
        $given = $vector['given'] ?? [];
        $givenObj = $vectorObj->given ?? new stdClass;
        $clock = new BridgeClock(is_array($given) ? $given : []);
        $this->world = [
            'principals' => [],
            'profiles' => [],
            'subject_id' => null,
            'idem' => [],
            'initial_revision' => null,
        ];

        $seedPrincipal = function (array $row): int {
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
            $this->world['principals'][$r['id']] = $r;

            return (int) BridgeCommon::num($r['id']);
        };

        if (! empty($given['principal'])) {
            $this->world['subject_id'] = $seedPrincipal($given['principal']);
        }
        foreach (($given['existing'] ?? []) as $row) {
            $id = $seedPrincipal($row);
            if ($this->world['subject_id'] === null) {
                $this->world['subject_id'] = $id;
            }
        }
        foreach (($given['principals'] ?? []) as $row) {
            $seedPrincipal($row);
        }
        if (! empty($given['profile'])) {
            $p = [
                'display_name' => '',
                'locale' => null,
                'timezone' => null,
                'avatar_ref' => null,
                'revision' => 1,
                'created_at' => null,
                'updated_at' => null,
                'created_by' => null,
                'updated_by' => null,
            ];
            foreach ($given['profile'] as $k => $v) {
                $p[$k] = $v;
            }
            $this->world['profiles'][$p['user_id']] = $p;
        }
        foreach (($given['existing'] ?? []) as $row) {
            $id = $row['id'];
            if (! isset($this->world['profiles'][$id])) {
                $this->world['profiles'][$id] = [
                    'user_id' => $row['id'],
                    'display_name' => '',
                    'locale' => null,
                    'timezone' => null,
                    'avatar_ref' => null,
                    'revision' => 1,
                    'created_at' => null,
                    'updated_at' => null,
                    'created_by' => null,
                    'updated_by' => null,
                ];
            }
        }

        $sid = $this->world['subject_id'];
        $this->world['initial_revision'] = $sid !== null
            ? ($this->world['principals'][$sid]['revision'] ?? null)
            : null;
        $idemTtl = $given['declared_idempotency_ttl_ms'] ?? null;

        $this->world = ($this->persist)($this->world);

        $steps = $given['steps'] ?? [];
        $stepsObj = isset($givenObj->steps) && is_array($givenObj->steps) ? $givenObj->steps : [];
        foreach ($steps as $i => $step) {
            $stepObj = $stepsObj[$i] ?? new stdClass;
            $this->doStep($step, $stepObj, $given, $clock, $idemTtl);
            $this->world = ($this->persist)($this->world);
        }

        return $this->assemble($given);
    }

    private function noteFirst(array $err): void
    {
        if ($this->firstError === null) {
            $this->firstError = $err;
        }
    }

    private function unresolvable(): array
    {
        return BridgeCommon::envelope(
            'actor.unresolvable',
            'unauthenticated',
            "The operation's actor cannot be resolved."
        );
    }

    private function doStep(array $step, stdClass $stepObj, array $given, BridgeClock $clock, $idemTtl): void
    {
        $now = $clock->step($step);
        $op = $step['op'] ?? null;
        $principals = &$this->world['principals'];
        $profiles = &$this->world['profiles'];

        if ($op === 'createPrincipal') {
            if (! BridgeCommon::validActorForm($step['actor'] ?? null)) {
                $err = $this->unresolvable();
                $this->noteFirst($err);
                $this->createResults[] = ['error', $err];

                return;
            }
            $idemKeyRaw = $step['idempotencyKey'] ?? null;
            if ($idemKeyRaw !== null && ! BridgeCommon::validIdemKey($idemKeyRaw)) {
                $err = BridgeCommon::validation(
                    'users.invalid_input',
                    'That idempotency key is not valid for this operation.'
                );
                $this->noteFirst($err);
                $this->createResults[] = ['error', $err];

                return;
            }
            $idemNs = $idemKeyRaw !== null
                ? BridgeCommon::idemKey('users', ! empty($step['actor']) ? $step['actor'] : 'anonymous', $op, $idemKeyRaw)
                : null;
            // The fingerprint body is the input AS GIVEN, built
            // from the object form so {} vs [] and {"0":..} vs
            // [..] stay distinct; absent means {}.
            $bodyFp = BridgeCommon::bodyFingerprint(
                ! property_exists($stepObj, 'input')
                    ? new JObj([])
                    : BridgeCommon::fromObjectForm($stepObj->input),
                false
            );
            if ($idemNs !== null && isset($this->world['idem'][$idemNs])
                && $idemTtl !== null
                && $now > $this->world['idem'][$idemNs][2] + $idemTtl) {
                unset($this->world['idem'][$idemNs]);
            }
            if ($idemNs !== null && isset($this->world['idem'][$idemNs])) {
                [$oldFp, $oldId] = $this->world['idem'][$idemNs];
                if ($oldFp === $bodyFp) {
                    $this->createResults[] = ['replay', ['id' => $oldId]];
                } else {
                    $err = BridgeCommon::conflict(
                        'users.idempotency_conflict',
                        'That idempotency key was already used with a different request.'
                    );
                    $this->noteFirst($err);
                    $this->createResults[] = ['error', $err];
                }

                return;
            }
            // An absent input defaults to {} (an object); a
            // present non-object input (array, null, scalar) is
            // a rejection. The object form decides, as in the
            // oracle (assoc decode collapses {} and []).
            $inputPresent = property_exists($stepObj, 'input');
            if ($inputPresent && ! ($stepObj->input instanceof stdClass)) {
                $err = BridgeCommon::validation(
                    'users.invalid_input',
                    'The request body must be a JSON object.'
                );
                $this->noteFirst($err);
                $this->createResults[] = ['error', $err];

                return;
            }
            $input = $inputPresent ? $step['input'] : [];
            $ident = is_array($input) ? ($input['identityKey'] ?? null) : null;
            if (! is_string($ident)) {
                $err = BridgeCommon::validation(
                    'users.invalid_input',
                    'That input is not valid for this operation.'
                );
                $this->noteFirst($err);
                $this->createResults[] = ['error', $err];

                return;
            }
            $key = BridgeCommon::norm($ident);
            $dup = false;
            foreach ($principals as $p) {
                if (($p['identity_key'] ?? null) === $key && ($p['status'] ?? null) !== 'purged') {
                    $dup = true;
                    break;
                }
            }
            if ($dup) {
                $err = BridgeCommon::conflict(
                    'users.duplicate_identity',
                    'A principal with this identity already exists.'
                );
                $this->noteFirst($err);
                $this->createResults[] = ['error', $err];

                return;
            }
            $pid = BridgeCommon::nextId(array_values($principals));
            $actor = $step['actor'] ?? null;
            $principals[$pid] = [
                'id' => $pid,
                'identity_key' => $key,
                'status' => 'invited',
                'invited_at' => $now,
                'activated_at' => null,
                'anonymised_at' => null,
                'purged_at' => null,
                'deleted_at' => null,
                'created_at' => $now,
                'created_by' => $actor,
                'status_actor' => $actor,
                'status_changed_at' => $now,
                'updated_at' => $now,
                'updated_by' => $actor,
                'revision' => 1,
            ];
            $profiles[$pid] = [
                'user_id' => $pid,
                'display_name' => '',
                'locale' => null,
                'timezone' => null,
                'avatar_ref' => null,
                'revision' => 1,
                'created_at' => $now,
                'created_by' => $actor,
                'updated_at' => $now,
                'updated_by' => $actor,
            ];
            $this->writes += 2;
            if ($idemNs !== null) {
                $this->world['idem'][$idemNs] = [$bodyFp, $pid, $now];
            }
            if ($this->world['subject_id'] === null) {
                $this->world['subject_id'] = $pid;
            }
            $this->createResults[] = ['created', ['id' => $pid]];
        } elseif ($op === 'transition') {
            if (! BridgeCommon::validActorForm($step['actor'] ?? null)) {
                $err = $this->unresolvable();
                $this->noteFirst($err);
                $this->observations['unresolvable_attempt'] = ['changed' => false, 'error' => $err];

                return;
            }
            $sid = $this->world['subject_id'];
            $row = &$principals[$sid];
            if (($row['deleted_at'] ?? null) !== null) {
                $err = BridgeCommon::conflict(
                    'users.deleted_row',
                    'That principal is deleted; restore it first.'
                );
                $this->noteFirst($err);
                $this->observations['deleted_attempt'] = ['changed' => false, 'error' => $err];

                return;
            }
            $to = $step['to'] ?? null;
            $expRev = $step['expectedRevision'] ?? null;
            if ($expRev !== null && ! BridgeCommon::validExpectedRevision($expRev)) {
                $err = BridgeCommon::validation(
                    'users.invalid_input',
                    'The expected revision must be an integer.'
                );
                $this->noteFirst($err);
                $this->observations['invalid_attempt'] = ['changed' => false, 'error' => $err];

                return;
            }
            if ($expRev !== null && $expRev !== ($row['revision'] ?? null)) {
                $err = BridgeCommon::conflict(
                    'users.stale_revision',
                    'The principal has changed; re-read and retry.'
                );
                $this->noteFirst($err);
                $this->observations['stale_attempt'] = ['changed' => false, 'error' => $err];

                return;
            }
            if (! in_array(($row['status'] ?? '').'>'.$to, self::LEGAL_TRANSITIONS, true)) {
                $err = BridgeCommon::conflict(
                    'users.illegal_transition',
                    'That lifecycle transition is not permitted.'
                );
                $this->noteFirst($err);

                return;
            }
            if ($to === 'purged') {
                $days = BridgeCommon::retentionDays($given['retention_declaration'] ?? null);
                if ($days === null) {
                    $err = BridgeCommon::conflict(
                        'users.purge_gate',
                        'No retention condition has been declared for purge.'
                    );
                    $this->noteFirst($err);

                    return;
                }
                if (($row['anonymised_at'] ?? null) !== null
                    && $now < BridgeCommon::num($row['anonymised_at']) + $days * BridgeCommon::DAY_MS) {
                    $err = BridgeCommon::conflict(
                        'users.purge_gate',
                        'The retention condition for purge is not yet met.'
                    );
                    $this->noteFirst($err);

                    return;
                }
            }
            $frm = $row['status'] ?? null;
            $actor = $step['actor'] ?? null;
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
                if (isset($profiles[$row['id']])) {
                    $prof = &$profiles[$row['id']];
                    $prof['display_name'] = '';
                    $prof['locale'] = null;
                    $prof['timezone'] = null;
                    $prof['avatar_ref'] = null;
                    $prof['revision'] = (int) BridgeCommon::num($prof['revision'] ?? 1) + 1;
                    unset($prof);
                }
            }
            if ($to === 'purged') {
                $row['purged_at'] = $now;
                $row['identity_key'] = null;
                unset($profiles[$row['id']]);
            }
            $this->writes += 1;
            $snap = $row;
            unset($row);
            if ($to === 'suspended') {
                $this->observations['after_suspend'] = $snap;
            } elseif ($to === 'active' && $frm === 'suspended') {
                $this->observations['after_reinstate'] = $snap;
            } else {
                $this->observations['after_'.$to] = $snap;
            }
        } elseif ($op === 'updateProfile') {
            if (! BridgeCommon::validActorForm($step['actor'] ?? null)) {
                $err = $this->unresolvable();
                $this->noteFirst($err);
                $this->observations['unresolvable_attempt'] = ['changed' => false, 'error' => $err];

                return;
            }
            $sid = $this->world['subject_id'];
            $prow = $sid !== null ? ($principals[$sid] ?? null) : null;
            if ($prow !== null && ($prow['deleted_at'] ?? null) !== null) {
                $err = BridgeCommon::conflict(
                    'users.deleted_row',
                    'That principal is deleted; restore it first.'
                );
                $this->noteFirst($err);
                $this->observations['deleted_attempt'] = ['changed' => false, 'error' => $err];

                return;
            }
            $profExists = $sid !== null && isset($profiles[$sid]);
            $expRev = $step['expectedRevision'] ?? null;
            if ($expRev !== null && ! BridgeCommon::validExpectedRevision($expRev)) {
                $err = BridgeCommon::validation(
                    'users.invalid_input',
                    'The expected revision must be an integer.'
                );
                $this->noteFirst($err);
                $this->observations['invalid_attempt'] = ['changed' => false, 'error' => $err];

                return;
            }
            if ($profExists && $expRev !== null
                && $expRev !== ($profiles[$sid]['revision'] ?? 1)) {
                $err = BridgeCommon::conflict(
                    'users.stale_revision',
                    'The profile has changed; re-read and retry.'
                );
                $this->noteFirst($err);
                $this->observations['stale_attempt'] = ['changed' => false, 'error' => $err];

                return;
            }
            $input = array_key_exists('input', $step) ? $step['input'] : [];
            $inputIsObj = ! property_exists($stepObj, 'input') || $stepObj->input instanceof stdClass;
            if (! $inputIsObj) {
                $err = BridgeCommon::validation(
                    'users.invalid_input',
                    'The request body must be a JSON object.'
                );
                $this->noteFirst($err);
                $this->observations['invalid_attempt'] = ['changed' => false, 'error' => $err];

                return;
            }
            if ($profExists) {
                $prof = &$profiles[$sid];
                foreach (['display_name', 'locale', 'timezone', 'avatar_ref'] as $field) {
                    if (is_array($input) && array_key_exists($field, $input)) {
                        $prof[$field] = $input[$field];
                    }
                }
                $prof['revision'] = (int) BridgeCommon::num($prof['revision'] ?? 1) + 1;
                $prof['updated_at'] = $now;
                $prof['updated_by'] = $step['actor'] ?? null;
                unset($prof);
                $this->writes += 1;
            }
        } elseif ($op === 'deletePrincipal') {
            if (! BridgeCommon::validActorForm($step['actor'] ?? null)) {
                $err = $this->unresolvable();
                $this->noteFirst($err);
                $this->observations['unresolvable_attempt'] = ['changed' => false, 'error' => $err];

                return;
            }
            $sid = $this->world['subject_id'];
            $row = &$principals[$sid];
            if (($row['deleted_at'] ?? null) === null) {
                $row['deleted_at'] = $now;
                $row['deleted_by'] = $step['actor'] ?? null;
                $row['revision'] = (int) BridgeCommon::num($row['revision'] ?? 0) + 1;
                $row['updated_at'] = $now;
                $row['updated_by'] = $step['actor'] ?? null;
                $this->writes += 1;
            }
            $this->observations['after_delete_principal_row'] = $row;
            unset($row);
        } elseif ($op === 'restorePrincipal') {
            if (! BridgeCommon::validActorForm($step['actor'] ?? null)) {
                $err = $this->unresolvable();
                $this->noteFirst($err);
                $this->observations['unresolvable_attempt'] = ['changed' => false, 'error' => $err];

                return;
            }
            $sid = $this->world['subject_id'];
            $row = &$principals[$sid];
            if (($row['deleted_at'] ?? null) !== null) {
                $row['deleted_at'] = null;
                $row['deleted_by'] = null;
                $row['revision'] = (int) BridgeCommon::num($row['revision'] ?? 0) + 1;
                $row['updated_at'] = $now;
                $row['updated_by'] = $step['actor'] ?? null;
                $this->writes += 1;
            }
            $this->observations['after_restore'] = $row;
            unset($row);
        } elseif ($op === 'listPrincipals') {
            $filt = array_key_exists('filter', $step) ? $step['filter'] : [];
            $filtIsObj = ! property_exists($stepObj, 'filter') || $stepObj->filter instanceof stdClass;
            if (! $filtIsObj || ! is_array($filt)) {
                $err = BridgeCommon::validation(
                    'users.invalid_input',
                    'That filter is not valid for this list.'
                );
                $this->noteFirst($err);

                return;
            }
            $declaredFilters = ['status', 'identity_key'];
            $undeclared = array_values(array_diff(array_keys($filt), $declaredFilters));
            if (count($undeclared) > 0) {
                $err = BridgeCommon::validation(
                    'users.undeclared_filter',
                    'That filter field is not declared for this list.'
                );
                $this->noteFirst($err);

                return;
            }
            $sort = $step['sort'] ?? null;
            if ($sort !== null && $sort !== 'declared-default' && $sort !== 'created_at') {
                $err = BridgeCommon::validation(
                    'users.undeclared_sort',
                    'That sort key is not declared for this list.'
                );
                $this->noteFirst($err);

                return;
            }
            $rows = [];
            foreach ($principals as $p) {
                if (empty($p['deleted_at']) && ($p['status'] ?? null) !== 'purged') {
                    $rows[] = $p;
                }
            }
            $filtNorm = [];
            foreach ($filt as $fk => $fvRaw) {
                $fv = $fk === 'identity_key' ? BridgeCommon::norm($fvRaw) : $fvRaw;
                $filtNorm[$fk] = $fv;
                $rows = array_values(array_filter(
                    $rows,
                    fn ($p) => ($p[$fk] ?? null) === $fv
                ));
            }
            usort($rows, function ($a, $b) {
                $ca = BridgeCommon::numOr0($a['created_at'] ?? null);
                $cb = BridgeCommon::numOr0($b['created_at'] ?? null);
                if ($ca !== $cb) {
                    return $ca <=> $cb;
                }

                return BridgeCommon::num($a['id']) <=> BridgeCommon::num($b['id']);
            });
            $totalMode = $given['declared_total_mode'] ?? 'exact';
            if ($totalMode === 'estimated') {
                if ($this->estimateTotal === null) {
                    $this->estimateTotal = count($rows);
                }
                $reported = $this->estimateTotal;
            } elseif ($totalMode === 'absent') {
                $reported = null;
            } else {
                $reported = count($rows);
            }
            $size = min((int) BridgeCommon::num(array_key_exists('pageSize', $step) ? $step['pageSize'] : 100), 100);
            if (array_key_exists('cursor', $step)) {
                $token = $step['cursor'];
                $start = 0;
                if ($token !== null) {
                    $payload = BridgeCommon::parseCursor('users', new JObj($filtNorm), $token);
                    if ($payload === null) {
                        $err = BridgeCommon::validation(
                            'users.invalid_cursor',
                            'That cursor is not valid for this list.'
                        );
                        $this->noteFirst($err);

                        return;
                    }
                    $lifetime = $given['declared_cursor_lifetime_ms'] ?? null;
                    if ($lifetime !== null && $now > $payload['iat'] + $lifetime) {
                        $err = BridgeCommon::validation(
                            'users.cursor_expired',
                            'That cursor has expired.'
                        );
                        $this->noteFirst($err);

                        return;
                    }
                    $pos = [$payload['k'][0], $payload['k'][1]];
                    while ($start < count($rows)) {
                        $ca = BridgeCommon::numOr0($rows[$start]['created_at'] ?? null);
                        $id = BridgeCommon::num($rows[$start]['id']);
                        // Numeric comparison, not ===: $ca is a
                        // float, $pos[0] an int — in the oracle
                        // both are Python numbers and compare by
                        // value.
                        if ($ca < $pos[0] || ($ca == $pos[0] && $id <= $pos[1])) {
                            $start++;
                        } else {
                            break;
                        }
                    }
                }
                $served = array_slice($rows, $start, $size);
                $ids = array_map(fn ($p) => (int) BridgeCommon::num($p['id']), $served);
                $this->cursorPages[] = $ids;
                $this->observations['cursor_pages'] = $this->cursorPages;
                if (count($served) > 0 && $start + $size < count($rows)) {
                    $last = $served[count($served) - 1];
                    $this->observations['next_cursor'] = BridgeCommon::mintCursor(
                        'users',
                        new JObj($filtNorm),
                        [(int) BridgeCommon::numOr0($last['created_at'] ?? null), (int) BridgeCommon::num($last['id'])],
                        $now
                    );
                } else {
                    $this->observations['next_cursor'] = null;
                }
            } else {
                $page = (int) BridgeCommon::num(array_key_exists('page', $step) ? $step['page'] : 1);
                $ids = array_map(
                    fn ($p) => (int) BridgeCommon::num($p['id']),
                    array_slice($rows, ($page - 1) * $size, $size)
                );
                $this->listRuns[] = [$step, $ids];
                $this->observations['page_'.$page] = $ids;
            }
            $this->observations['reported_total'] = $reported;
            $this->observations['total_kind'] =
                ($totalMode === 'estimated' || $totalMode === 'absent') ? $totalMode : 'exact';
        } else {
            throw new \RuntimeException('unknown users op: '.json_encode($op));
        }
    }

    private function assemble(array $given): array
    {
        $result = $this->observations;
        $principals = $this->world['principals'];
        $profiles = $this->world['profiles'];
        $sid = $this->world['subject_id'];
        if ($sid !== null) {
            $prow = $principals[$sid];
            $result['principal'] = $prow;
            if (isset($profiles[$sid])) {
                $pr = $profiles[$sid];
                $pr['exists'] = true;
                $result['profile'] = $pr;
            } else {
                $result['profile'] = ['user_id' => $sid, 'exists' => false];
            }
            $result['revision_unchanged'] = ($prow['revision'] ?? null) === $this->world['initial_revision'];
        }
        if ($this->firstError !== null) {
            $result['error'] = $this->firstError;
        }
        $result['principals_total'] = count($principals);
        $result['users_total'] = count($principals);
        $result['profiles_total'] = count($profiles);
        $result['writes'] = $this->writes;
        if (! empty($given['external_row'])) {
            $ext = $given['external_row'];
            $raw = array_key_exists('created_by', $ext) ? $ext['created_by'] : '';
            $ref = $raw === null ? 'None' : (is_string($raw) ? $raw : (string) $raw);
            if ($ref === 'anonymous') {
                $ext['resolvable_as_actor'] = true;
            } elseif (str_starts_with($ref, 'system:')
                && preg_match('/\A[a-z][a-z0-9_-]*\z/', substr($ref, 7)) === 1) {
                $ext['resolvable_as_actor'] = true;
            } elseif (str_starts_with($ref, 'principal:')) {
                $token = substr($ref, 10);
                $found = false;
                foreach ($principals as $p) {
                    if ((string) $p['id'] === $token) {
                        $found = true;
                        break;
                    }
                }
                $ext['resolvable_as_actor'] = $token !== '' && $found;
            } else {
                $ext['resolvable_as_actor'] = false;
            }
            $result['external_row'] = $ext;
        }
        if (count($this->createResults) > 0) {
            [, $res] = $this->createResults[0];
            $result['first_result'] = $res;
            if (count($this->createResults) > 1) {
                [$kind2, $res2] = $this->createResults[1];
                $rr = $res2;
                if ($kind2 === 'replay') {
                    $rr['same_principal'] = ($res2['id'] ?? null) === ($res['id'] ?? null);
                }
                $result['replay_result'] = $rr;
            }
        }
        if (count($this->listRuns) >= 2) {
            [$firstStep, $firstIds] = $this->listRuns[0];
            [$lastStep, $lastIds] = $this->listRuns[count($this->listRuns) - 1];
            $result['second_run_identical'] =
                ($firstStep['page'] ?? null) === ($lastStep['page'] ?? null)
                    ? $firstIds === $lastIds
                    : false;
        }

        return $result;
    }
}
