<?php

/**
 * ApiTokensBridge — the API Tokens slice of the LaraSlice
 * conformance bridge: a faithful PHP port of run_apitokens in
 * the standard's reference runtime (reference_runtime.py).
 * Tokens and the idempotency records are written through to
 * the SQL store and reloaded after seeding and after every
 * step, so observations are computed over persisted state.
 * Principals (the Users registry the slice reads) ride in the
 * same world: the cross-slice principalStateChanged event
 * mutates them, so they are persisted and reloaded too.
 */

declare(strict_types=1);

namespace LaraSlice\Bridge;

use stdClass;

final class ApiTokensBridge
{
    /** @var array<string, mixed> */
    private array $world;

    private $persist;

    private static function tokenDefaults(): array
    {
        return ['label' => '', 'scopes' => '', 'expires_at' => null,
            'last_used_at' => null, 'revoked_at' => null,
            'revoked_reason' => null, 'revision' => 1,
            'created_at' => null, 'created_by' => null,
            'updated_at' => null, 'updated_by' => null];
    }

    public function run(array $vector, stdClass $vectorObj, callable $persist): array
    {
        $this->persist = $persist;
        $given = $vector['given'] ?? [];
        $givenObj = $vectorObj->given ?? new stdClass;
        $stepsObj = isset($givenObj->steps) && is_array($givenObj->steps) ? $givenObj->steps : [];
        $clock = new BridgeClock(is_array($given) ? $given : []);

        $principals = [];
        foreach (($given['principals'] ?? []) as $row) {
            $principals[$row['id']] = $row;
        }
        if (! empty($given['principal'])) {
            $principals[$given['principal']['id']] = $given['principal'];
        }
        $actors = $given['actors'] ?? [];

        $tokens = [];
        foreach (($given['tokens'] ?? []) as $row) {
            $r = array_merge(self::tokenDefaults(), $row);
            $tokens[$r['id']] = $r;
        }

        $this->world = ($this->persist)(['tokens' => $tokens, 'idem' => [], 'principals' => $principals]);
        $tokens = $this->world['tokens'];
        $idem = $this->world['idem'];
        $principals = $this->world['principals'];

        $idemTtl = $given['declared_idempotency_ttl_ms'] ?? null;
        $writes = 0;
        $firstError = null;
        $subject = null;
        $issueResult = null;
        $presentResult = null;
        $listResult = null;
        $listResults = [];
        $cursorPages = [];
        $reportedTotal = null;
        $nextCursor = null;

        $fail = function (array $err) use (&$firstError): void {
            if ($firstError === null) {
                $firstError = $err;
            }
        };
        $sync = function () use (&$tokens, &$idem, &$principals): void {
            $this->world = ($this->persist)(['tokens' => $tokens, 'idem' => $idem, 'principals' => $principals]);
            $tokens = $this->world['tokens'];
            $idem = $this->world['idem'];
            $principals = $this->world['principals'];
        };
        $privileged = function ($actor) use ($actors): bool {
            if (is_string($actor) && str_starts_with($actor, 'system:')) {
                return true;
            }

            return ! empty(($actors[$actor] ?? [])['privileged']);
        };
        $actorPrincipal = static function ($actor) {
            if (is_string($actor) && str_starts_with($actor, 'principal:')) {
                $token = substr($actor, strlen('principal:'));

                return ctype_digit($token) ? (int) $token : $token;
            }

            return null;
        };
        $tokenInvalid = BridgeCommon::envelope('apitokens.token_invalid', 'unauthenticated', 'Token is not valid.');

        foreach (($given['steps'] ?? []) as $si => $step) {
            $now = $clock->step($step);
            $op = $step['op'] ?? null;
            $actor = $step['actor'] ?? null;
            $stepObj = $stepsObj[$si] ?? new stdClass;

            if ($op === 'principalStateChanged') {
                // Cross-slice environment event: not an apitokens
                // operation, writes no token row, no actor gate.
                $pid = $step['principal'] ?? null;
                if ($pid !== null && isset($principals[$pid])) {
                    $principals[$pid]['status'] = $step['to'] ?? null;
                }
                $sync();

                continue;
            }

            if ($op === 'issueToken') {
                if (! BridgeCommon::validActorForm($actor)) {
                    $fail(BridgeCommon::envelope('actor.unresolvable', 'unauthenticated', "The operation's actor cannot be resolved."));
                    $sync();

                    continue;
                }
                $inp = $step['input'] ?? [];
                $idemKeyRaw = $step['idempotencyKey'] ?? null;
                if ($idemKeyRaw !== null && ! BridgeCommon::validIdemKey($idemKeyRaw)) {
                    $err = BridgeCommon::validation('apitokens.invalid_input', 'That idempotency key is not valid for this operation.');
                    $fail($err);
                    $issueResult = ['error' => $err];
                    $sync();

                    continue;
                }
                $presenter = $actor ?: 'anonymous';
                $idemNs = $idemKeyRaw !== null
                    ? BridgeCommon::idemKey('apitokens', $presenter, $op, $idemKeyRaw)
                    : null;
                $fpBody = property_exists($stepObj, 'input')
                    ? BridgeCommon::fromObjectForm($stepObj->input)
                    : new JObj([]);
                $bodyFp = BridgeCommon::bodyFingerprint($fpBody, false);
                if ($idemNs !== null && array_key_exists($idemNs, $idem)
                    && $idemTtl !== null && $now > $idem[$idemNs][2] + $idemTtl) {
                    unset($idem[$idemNs]);
                }
                if ($idemNs !== null && array_key_exists($idemNs, $idem)) {
                    [$oldFp, $oldId] = $idem[$idemNs];
                    if ($oldFp === $bodyFp) {
                        $old = $tokens[$oldId];
                        $issueResult = ['expires_at' => $old['expires_at'], 'id' => $oldId,
                            'status' => 'issued', 'user_id' => $old['user_id']];
                    } else {
                        $err = BridgeCommon::conflict('apitokens.idempotency_conflict', 'That idempotency key was already used with a different request.');
                        $fail($err);
                        $issueResult = ['error' => $err];
                    }
                    $sync();

                    continue;
                }
                if (property_exists($stepObj, 'input') && ! ($stepObj->input instanceof stdClass)) {
                    $err = BridgeCommon::validation('apitokens.invalid_input', 'The request body must be a JSON object.');
                    $fail($err);
                    $issueResult = ['error' => $err];
                    $sync();

                    continue;
                }
                $targetId = is_array($inp) ? ($inp['principal'] ?? null) : null;
                $target = ($targetId !== null && isset($principals[$targetId])) ? $principals[$targetId] : null;
                if ($target === null) {
                    $err = BridgeCommon::envelope('apitokens.principal_not_found', 'not-found', 'That principal does not exist.');
                    $fail($err);
                    $issueResult = ['error' => $err];
                    $sync();

                    continue;
                }
                if (($target['status'] ?? null) !== 'active') {
                    $err = BridgeCommon::conflict('apitokens.principal_not_active', 'Tokens can be issued only to an active principal.');
                    $fail($err);
                    $issueResult = ['error' => $err];
                    $sync();

                    continue;
                }
                if (! $privileged($actor) && $actorPrincipal($actor) !== $targetId) {
                    $err = BridgeCommon::envelope('apitokens.forbidden', 'forbidden', 'That actor may not issue tokens for another principal.');
                    $fail($err);
                    $issueResult = ['error' => $err];
                    $sync();

                    continue;
                }
                $label = is_array($inp) ? ($inp['label'] ?? null) : null;
                if (! is_string($label) || $label === '') {
                    $err = BridgeCommon::validation('apitokens.invalid_input', 'That input is not valid for this operation.');
                    $fail($err);
                    $issueResult = ['error' => $err];
                    $sync();

                    continue;
                }
                $scopes = is_array($inp) ? ($inp['scopes'] ?? null) : null;
                if (! is_array($scopes) || $scopes === []) {
                    $err = BridgeCommon::validation('apitokens.scopes_required', 'At least one scope is required.');
                    $fail($err);
                    $issueResult = ['error' => $err];
                    $sync();

                    continue;
                }
                $badScope = false;
                foreach ($scopes as $s) {
                    if (! is_string($s) || ($s !== '*' && preg_match('/^[a-z][a-z0-9_-]*(\.[a-z][a-z0-9_-]*)*\z/', $s) !== 1)) {
                        $badScope = true;
                        break;
                    }
                }
                if ($badScope) {
                    $err = BridgeCommon::validation('apitokens.invalid_input', 'That input is not valid for this operation.');
                    $fail($err);
                    $issueResult = ['error' => $err];
                    $sync();

                    continue;
                }
                if (in_array('*', $scopes, true) && ! $privileged($actor)) {
                    $err = BridgeCommon::envelope('apitokens.wildcard_forbidden', 'forbidden', 'The wildcard scope requires a privileged actor.');
                    $fail($err);
                    $issueResult = ['error' => $err];
                    $sync();

                    continue;
                }
                $expiresAt = is_array($inp) ? ($inp['expiresAt'] ?? null) : null;
                if ($expiresAt !== null && ! is_int($expiresAt)) {
                    $err = BridgeCommon::validation('apitokens.invalid_input', 'That input is not valid for this operation.');
                    $fail($err);
                    $issueResult = ['error' => $err];
                    $sync();

                    continue;
                }
                $tid = BridgeCommon::nextId(array_values($tokens));
                $bearer = 'tok-'.$tid.'-'.$now;
                $tokens[$tid] = ['id' => $tid, 'user_id' => $targetId,
                    'token_hash' => hash('sha256', $bearer), 'label' => $label,
                    'scopes' => implode(' ', $scopes), 'expires_at' => $expiresAt,
                    'last_used_at' => null, 'revoked_at' => null, 'revoked_reason' => null,
                    'revision' => 1, 'created_at' => $now, 'created_by' => $actor,
                    'updated_at' => $now, 'updated_by' => $actor];
                $writes++;
                $subject = $tid;
                if ($idemNs !== null) {
                    $idem[$idemNs] = [$bodyFp, $tid, $now];
                }
                $issueResult = ['bearer' => $bearer, 'id' => $tid, 'status' => 'issued'];
            } elseif ($op === 'presentToken') {
                // Bearer operation: no actor gate (AT-R10).
                $presented = ($step['input'] ?? [])['token'] ?? null;
                $digest = is_string($presented) ? hash('sha256', $presented) : null;
                $tok = null;
                if ($digest !== null) {
                    foreach ($tokens as $t) {
                        if (hash_equals((string) ($t['token_hash'] ?? ''), $digest)) {
                            $tok = $t;
                            break;
                        }
                    }
                }
                $valid = false;
                if ($tok !== null && ($tok['revoked_at'] ?? null) === null
                    && (($tok['expires_at'] ?? null) === null || $now < $tok['expires_at'])) {
                    $owner = $principals[$tok['user_id']] ?? null;
                    $valid = $owner !== null && ($owner['status'] ?? null) === 'active';
                }
                if ($valid) {
                    $tokens[$tok['id']]['last_used_at'] = $now;
                    $presentResult = ['principal_id' => $tok['user_id'],
                        'scopes' => ($tok['scopes'] ?? '') !== '' ? explode(' ', $tok['scopes']) : [],
                        'token_id' => $tok['id'], 'valid' => true];
                    $subject = $tok['id'];
                } else {
                    $presentResult = ['error' => $tokenInvalid, 'valid' => false];
                    if ($tok !== null) {
                        $subject = $tok['id'];
                    }
                }
            } elseif ($op === 'revokeToken') {
                if (! BridgeCommon::validActorForm($actor)) {
                    $fail(BridgeCommon::envelope('actor.unresolvable', 'unauthenticated', "The operation's actor cannot be resolved."));
                    $sync();

                    continue;
                }
                $tokId = $step['token'] ?? null;
                $tok = ($tokId !== null && isset($tokens[$tokId])) ? $tokens[$tokId] : null;
                if ($tok === null) {
                    $fail(BridgeCommon::envelope('apitokens.not_found', 'not-found', 'That token does not exist.'));
                    $sync();

                    continue;
                }
                $subject = $tok['id'];
                if (! $privileged($actor) && $actorPrincipal($actor) !== $tok['user_id']) {
                    $fail(BridgeCommon::envelope('apitokens.forbidden', 'forbidden', 'That actor may not revoke this token.'));
                    $sync();

                    continue;
                }
                $exp = $step['expectedRevision'] ?? null;
                if ($exp !== null && ! BridgeCommon::validExpectedRevision($exp)) {
                    $fail(BridgeCommon::validation('apitokens.invalid_input', 'The expected revision must be an integer.'));
                    $sync();

                    continue;
                }
                if ($exp !== null && $exp !== $tok['revision']) {
                    $fail(BridgeCommon::conflict('apitokens.stale_revision', 'The token has changed; re-read and retry.'));
                    $sync();

                    continue;
                }
                if (($tok['revoked_at'] ?? null) !== null) {
                    $fail(BridgeCommon::conflict('apitokens.already_revoked', 'That token is already revoked.'));
                    $sync();

                    continue;
                }
                $tok['revoked_at'] = $now;
                $tok['revoked_reason'] = ($step['reason'] ?? null) ?: 'explicit';
                $tok['revision'] = $tok['revision'] + 1;
                $tok['updated_at'] = $now;
                $tok['updated_by'] = $actor;
                $tokens[$tok['id']] = $tok;
                $writes++;
            } elseif ($op === 'listTokens') {
                if (! BridgeCommon::validActorForm($actor)) {
                    $fail(BridgeCommon::envelope('actor.unresolvable', 'unauthenticated', "The operation's actor cannot be resolved."));
                    $sync();

                    continue;
                }
                $filt = $step['filter'] ?? [];
                if ((property_exists($stepObj, 'filter') && ! ($stepObj->filter instanceof stdClass)) || ! is_array($filt)) {
                    $fail(BridgeCommon::validation('apitokens.invalid_input', 'That filter is not valid for this list.'));
                    $sync();

                    continue;
                }
                $undeclared = false;
                foreach ($filt as $fk => $_) {
                    if (! in_array($fk, ['user_id', 'label'], true)) {
                        $undeclared = true;
                        break;
                    }
                }
                if ($undeclared) {
                    $fail(BridgeCommon::validation('apitokens.undeclared_filter', 'That filter field is not declared for this list.'));
                    $sync();

                    continue;
                }
                if ($privileged($actor)) {
                    $rows = array_values($tokens);
                } else {
                    $ap = $actorPrincipal($actor);
                    $rows = [];
                    foreach ($tokens as $t) {
                        if (($t['user_id'] ?? null) === $ap) {
                            $rows[] = $t;
                        }
                    }
                }
                foreach ($filt as $fk => $fv) {
                    $rows = array_values(array_filter($rows, static fn ($t) => ($t[$fk] ?? null) === $fv));
                }
                usort($rows, static fn ($a, $b) => [($a['created_at'] ?? 0), $a['id']] <=> [($b['created_at'] ?? 0), $b['id']]);
                $reportedTotal = count($rows);
                $size = min($step['pageSize'] ?? 100, 100);
                if (array_key_exists('cursor', $step)) {
                    $cursorToken = $step['cursor'];
                    $start = 0;
                    if ($cursorToken !== null) {
                        $payload = BridgeCommon::parseCursor('apitokens', new JObj($filt), $cursorToken,
                            ['sortField' => 'created_at', 'direction' => 'asc', 'listHandle' => 'listTokens', 'scope' => $actor]);
                        if ($payload === null) {
                            $fail(BridgeCommon::validation('apitokens.invalid_cursor', 'That cursor is not valid for this list.'));
                            $sync();

                            continue;
                        }
                        $lifetime = $given['declared_cursor_lifetime_ms'] ?? null;
                        if ($lifetime !== null && $now > $payload['iat'] + $lifetime) {
                            $fail(BridgeCommon::validation('apitokens.cursor_expired', 'That cursor has expired.'));
                            $sync();

                            continue;
                        }
                        $posCreated = $payload['k'][0];
                        $posId = $payload['k'][1];
                        while ($start < count($rows)) {
                            $c = $rows[$start]['created_at'] ?? 0;
                            if ($c < $posCreated || ($c === $posCreated && $rows[$start]['id'] <= $posId)) {
                                $start++;
                            } else {
                                break;
                            }
                        }
                    }
                    $served = array_slice($rows, $start, $size);
                    $cursorPages[] = array_map(static fn ($t) => $t['id'], $served);
                    if ($served !== [] && $start + $size < count($rows)) {
                        $last = $served[count($served) - 1];
                        $nextCursor = BridgeCommon::mintCursor('apitokens', new JObj($filt),
                            [($last['created_at'] ?? 0), $last['id']], $now,
                            ['sortField' => 'created_at', 'direction' => 'asc', 'listHandle' => 'listTokens', 'scope' => $actor]);
                    } else {
                        $nextCursor = null;
                    }
                } else {
                    $page = $step['page'] ?? 1;
                    $served = array_slice($rows, ($page - 1) * $size, $size);
                    $listResult = ['ids' => array_map(static fn ($t) => $t['id'], $served), 'total' => $reportedTotal];
                    $listResults[] = $listResult;
                }
            } else {
                throw new \RuntimeException('unknown apitokens op: '.var_export($op, true));
            }
            $sync();
        }

        $result = [];
        if ($subject !== null && isset($tokens[$subject])) {
            $result['token'] = $tokens[$subject];
        }
        $sorted = $tokens;
        ksort($sorted);
        $result['tokens'] = array_values($sorted);
        $result['tokens_total'] = count($tokens);
        $result['writes'] = $writes;
        if ($issueResult !== null) {
            $result['issue_result'] = $issueResult;
            $keys = array_keys($issueResult);
            sort($keys);
            $result['issue_result_keys'] = $keys;
        }
        if ($presentResult !== null) {
            $result['present_result'] = $presentResult;
        }
        if ($listResult !== null) {
            $result['list_result'] = $listResult;
        }
        if ($listResults !== []) {
            $result['list_results'] = $listResults;
        }
        if ($cursorPages !== []) {
            $result['cursor_pages'] = $cursorPages;
            $result['reported_total'] = $reportedTotal;
            $result['next_cursor'] = $nextCursor;
        }
        if ($firstError !== null) {
            $result['error'] = $firstError;
        }

        return $result;
    }
}
