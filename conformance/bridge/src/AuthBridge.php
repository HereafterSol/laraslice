<?php

/**
 * AuthBridge — the Auth slice of the LaraSlice conformance
 * bridge: a faithful PHP port of run_auth in the standard's
 * reference runtime (reference_runtime.py), mirroring the
 * verified TypeScript port (suite-auth.ts), including the §7.5
 * verifier record (a modelling device: the digest is a plain
 * SHA-256 of the fixture secret, exactly as in the oracle — see
 * ADAPTER.md's recorded deviations). State lives in a plain
 * array-shaped world; persist() writes it through to the SQL
 * store and returns the world as reloaded from the database,
 * after seeding and after every step.
 */

declare(strict_types=1);

namespace LaraSlice\Bridge;

use stdClass;

final class AuthBridge
{
    private array $world;

    private $persist;

    private array $result = [];

    private array $stepEnvelopes = [];

    private array $authOutcomes = [];

    private array $resultsWords = [];

    private int $issued = 0;

    private array $sessionsBefore = [];

    public function run(array $vector, stdClass $vectorObj, callable $persist): array
    {
        $this->persist = $persist;
        $given = $vector['given'] ?? [];
        $givenObj = $vectorObj->given ?? new stdClass;
        $clock = new BridgeClock(is_array($given) ? $given : []);
        $this->world = [
            'principal' => ! empty($given['principal']) ? $given['principal'] : null,
            'credential' => null,
            'recovery_cred' => null,
            'recovery_used' => false,
            'sessions' => [],
            'tokens' => [],
            'idem' => [],
        ];
        if (! empty($given['credential'])) {
            $cred = [
                'failed_attempts' => 0,
                'locked_until' => null,
                'last_used_at' => null,
                'secret' => null,
                'revision' => 1,
            ];
            foreach ($given['credential'] as $k => $v) {
                $cred[$k] = $v;
            }
            $this->world['credential'] = $cred;
        }
        $floor = $given['declared_hash_floor'] ?? null;
        if ($this->world['credential'] !== null) {
            $cred = &$this->world['credential'];
            if (! BridgeCommon::pyBool($cred['verifier_alg'] ?? null)) {
                $cred['verifier_alg'] = $floor !== null ? ($floor['alg'] ?? null) : 'sha256';
            }
            if (($cred['verifier_params'] ?? null) === null) {
                $cred['verifier_params'] = ($floor !== null
                    && ($cred['verifier_alg'] ?? null) === ($floor['alg'] ?? null))
                    ? (($floor['params'] ?? null) ?? [])
                    : [];
            }
            $this->recordVerifier($cred);
            unset($cred);
        }
        if (! empty($given['recovery_credential'])) {
            $rc = ['consumed_at' => null, 'expires_at' => null];
            foreach ($given['recovery_credential'] as $k => $v) {
                $rc[$k] = $v;
            }
            $this->world['recovery_cred'] = $rc;
        }
        $seedSession = function (array $row): void {
            $s = [
                'device_label' => '',
                'rotated_from' => null,
                'revoked_reason' => null,
                'revision' => 1,
            ];
            foreach ($row as $k => $v) {
                $s[$k] = $v;
            }
            $this->world['sessions'][$s['id']] = $s;
        };
        if (! empty($given['session'])) {
            $seedSession($given['session']);
        }
        foreach (($given['sessions'] ?? []) as $row) {
            $seedSession($row);
        }
        foreach (($given['api_tokens'] ?? []) as $row) {
            $t = ['revoked_reason' => null, 'revision' => 1];
            foreach ($row as $k => $v) {
                $t[$k] = $v;
            }
            $this->world['tokens'][$t['id']] = $t;
        }
        $idemTtl = $given['declared_idempotency_ttl_ms'] ?? null;
        // Raw decoded values, not float-unwrapped: int + int
        // must stay int, as in Python.
        $ttl = $given['declared_session_ttl_ms'] ?? 43200000;
        $policy = $given['declared_policy'] ?? [];
        $maxAttempts = is_array($policy) ? ($policy['max_failed_attempts'] ?? 5) : 5;
        $lockoutMs = is_array($policy) ? ($policy['lockout_ms'] ?? 900000) : 900000;
        $capabilities = $given['manifest_capabilities'] ?? [];

        $this->sessionsBefore = $this->world['sessions'];
        $this->world = ($this->persist)($this->world);

        $steps = $given['steps'] ?? [];
        $stepsObj = isset($givenObj->steps) && is_array($givenObj->steps) ? $givenObj->steps : [];
        foreach ($steps as $i => $step) {
            $stepObj = $stepsObj[$i] ?? new stdClass;
            $this->doStep($step, $stepObj, $given, $clock, $floor, $idemTtl, $ttl, $maxAttempts, $lockoutMs, $capabilities);
            $this->world = ($this->persist)($this->world);
        }

        return $this->assemble($clock);
    }

    // ------------------------------------------------ §7.5 verifier

    /** Python str() for the scalar shapes verifier params carry. */
    private static function pyStr($v): string
    {
        if (is_string($v)) {
            return $v;
        }
        if ($v === null) {
            return 'None';
        }
        if ($v === true) {
            return 'True';
        }
        if ($v === false) {
            return 'False';
        }
        if (is_int($v)) {
            return (string) $v;
        }
        if (is_float($v)) {
            return BridgeCommon::pyFloatRepr($v);
        }

        return (string) $v;
    }

    private static function verifierString($alg, $params, $secret): string
    {
        $digest = hash('sha256', is_string($secret) ? $secret : '');
        $parts = [(string) $alg];
        $params = is_array($params) ? $params : [];
        $keys = array_keys($params);
        sort($keys, SORT_STRING);
        if (count($keys) > 0) {
            $kv = [];
            foreach ($keys as $k) {
                $kv[] = $k.'='.self::pyStr($params[$k]);
            }
            $parts[] = implode(',', $kv);
        }
        $parts[] = $digest;

        return '$'.implode('$', $parts);
    }

    private function recordVerifier(array &$cred): void
    {
        $cred['verifier'] = self::verifierString(
            $cred['verifier_alg'] ?? null,
            $cred['verifier_params'] ?? [],
            $cred['secret'] ?? null
        );
    }

    private static function belowFloor(array $cred, array $floor): bool
    {
        if (($cred['verifier_alg'] ?? null) !== ($floor['alg'] ?? null)) {
            return true;
        }
        $params = $cred['verifier_params'] ?? [];
        $floorParams = $floor['params'] ?? [];
        foreach (($floorParams ?? []) as $k => $fv) {
            if (BridgeCommon::num(is_array($params) ? ($params[$k] ?? 0) : 0) < BridgeCommon::num($fv)) {
                return true;
            }
        }

        return false;
    }

    private function applyFloor(array &$cred, array $floor): void
    {
        $cred['verifier_alg'] = $floor['alg'] ?? null;
        $cred['verifier_params'] = ($floor['params'] ?? null) ?? [];
        $this->recordVerifier($cred);
    }

    // ------------------------------------------------------- helpers

    private function sessionStatus(array $sess, $now): string
    {
        if (($sess['revoked_at'] ?? null) !== null) {
            return 'revoked';
        }
        if ($now >= BridgeCommon::num($sess['expires_at'] ?? null)) {
            return 'expired';
        }

        return 'active';
    }

    private function issueSession($userId, $now, $ttl, $rotatedFrom = null): array
    {
        $sid = BridgeCommon::nextId(array_values($this->world['sessions']));
        $bearer = 'sess-'.$sid.'-'.$now;
        $this->world['sessions'][$sid] = [
            'id' => $sid,
            'user_id' => $userId,
            'expires_at' => $now + $ttl,
            'revoked_at' => null,
            'revoked_reason' => null,
            'rotated_from' => $rotatedFrom,
            'device_label' => '',
            'token_hash' => hash('sha256', $bearer),
            'token_stored_as_hash' => true,
            'plaintext_stored' => false,
        ];

        return $this->world['sessions'][$sid];
    }

    private function recoveryAuthorised(): bool
    {
        $rc = $this->world['recovery_cred'];

        return $rc !== null
            && ($rc['consumed_at'] ?? null) !== null
            && ! $this->world['recovery_used'];
    }

    private function revokeSuccessorChain(int $rootId, $now): void
    {
        $frontier = [$rootId];
        $seen = [];
        while (count($frontier) > 0) {
            $cur = array_pop($frontier);
            if (isset($seen[$cur])) {
                continue;
            }
            $seen[$cur] = true;
            foreach ($this->world['sessions'] as &$s2) {
                if (($s2['rotated_from'] ?? null) === $cur) {
                    $frontier[] = (int) BridgeCommon::num($s2['id']);
                    if (($s2['revoked_at'] ?? null) === null) {
                        $s2['revoked_at'] = $now;
                        $s2['revoked_reason'] = 'reuse_detected';
                    }
                }
            }
            unset($s2);
        }
    }

    private function buildAfterReuse(array $root, array $env): array
    {
        $reuse = ['error' => $env];
        $sorted = array_values($this->world['sessions']);
        usort($sorted, fn ($a, $b) => BridgeCommon::num($a['id']) <=> BridgeCommon::num($b['id']));
        foreach ($sorted as $s2) {
            $chain = $s2['rotated_from'] ?? null;
            $seen = [];
            while ($chain !== null && ! isset($seen[$chain])) {
                if ($chain === $root['id']) {
                    $reuse['session_'.$s2['id']] = $s2;
                    break;
                }
                $seen[$chain] = true;
                $parent = $this->world['sessions'][$chain] ?? null;
                $chain = $parent !== null ? ($parent['rotated_from'] ?? null) : null;
            }
        }

        return $reuse;
    }

    private static function verificationFailed(): array
    {
        return BridgeCommon::envelope('auth.verification_failed', 'unauthenticated', 'Verification failed.');
    }

    private static function sessionInvalid(): array
    {
        return BridgeCommon::envelope('auth.session_invalid', 'unauthenticated', 'Session is not valid.');
    }

    // --------------------------------------------------------- steps

    private function doStep(array $step, stdClass $stepObj, array $given, BridgeClock $clock, $floor, $idemTtl, $ttl, $maxAttempts, $lockoutMs, array $capabilities): void
    {
        $now = $clock->step($step);
        $op = $step['op'] ?? null;
        $principal = $this->world['principal'];

        if ($op === 'authenticate') {
            $inpPresent = property_exists($stepObj, 'input');
            $inpRaw = $inpPresent ? $step['input'] : [];
            $idemKeyRaw = $step['idempotencyKey'] ?? null;
            if ($idemKeyRaw !== null && ! BridgeCommon::validIdemKey($idemKeyRaw)) {
                $err = BridgeCommon::validation(
                    'auth.invalid_input',
                    'That idempotency key is not valid for this operation.'
                );
                $this->stepEnvelopes[] = $err;
                $this->resultsWords[] = 'validation_failed';

                return;
            }
            $idemNs = $idemKeyRaw !== null
                ? BridgeCommon::idemKey('auth', ! empty($step['actor']) ? $step['actor'] : 'anonymous', $op, $idemKeyRaw)
                : null;
            // Fingerprint body: the input with its secret
            // NFC-normalised (a copy; the raw input is kept for
            // the outcome bookkeeping), built from the OBJECT
            // form so {} vs [] and {"0":..} vs [..] stay
            // distinct, as the oracle's fingerprint sees them.
            if ($inpPresent) {
                $fpBody = BridgeCommon::fromObjectForm($stepObj->input);
                if ($fpBody instanceof JObj
                    && isset($fpBody->map['secret'])
                    && is_string($fpBody->map['secret'])) {
                    $fpBody->map['secret'] = BridgeCommon::nfc($fpBody->map['secret']);
                }
            } else {
                $fpBody = new JObj([]);
            }
            $bodyFp = BridgeCommon::bodyFingerprint($fpBody, true);
            if ($idemNs !== null && isset($this->world['idem'][$idemNs])
                && $idemTtl !== null
                && $now > $this->world['idem'][$idemNs][2] + $idemTtl) {
                unset($this->world['idem'][$idemNs]);
            }
            if ($idemNs !== null && isset($this->world['idem'][$idemNs])) {
                [$oldFp, $oldId] = $this->world['idem'][$idemNs];
                if ($oldFp === $bodyFp) {
                    $this->resultsWords[] = 'success';
                    $this->result['replay_result'] = ['id' => $oldId, 'status' => 'issued'];
                } else {
                    $err = BridgeCommon::conflict(
                        'auth.idempotency_conflict',
                        'That idempotency key was already used with a different request.'
                    );
                    $this->stepEnvelopes[] = $err;
                    $this->resultsWords[] = 'idempotency_conflict';
                }

                return;
            }
            if ($inpPresent && ! ($stepObj->input instanceof stdClass)) {
                $err = BridgeCommon::validation(
                    'auth.invalid_input',
                    'The request body must be a JSON object.'
                );
                $this->stepEnvelopes[] = $err;
                $this->resultsWords[] = 'validation_failed';

                return;
            }
            $inp = is_array($inpRaw) ? $inpRaw : [];
            $target = null;
            if ($principal !== null
                && BridgeCommon::norm($inp['identityKey'] ?? null) === BridgeCommon::norm($principal['identity_key'] ?? null)) {
                $target = $principal;
            }
            $cred = null;
            if ($target !== null && $this->world['credential'] !== null
                && ($this->world['credential']['user_id'] ?? null) === ($target['id'] ?? null)) {
                $cred = &$this->world['credential'];
            }
            if ($cred !== null
                && ($cred['locked_until'] ?? null) !== null
                && $now >= BridgeCommon::num($cred['locked_until'])) {
                $cred['locked_until'] = null;
                $cred['failed_attempts'] = 0;
            }
            $failed = false;
            if ($target === null || $cred === null) {
                $failed = true;
            } elseif (($target['status'] ?? null) !== 'active') {
                $failed = true;
            } elseif (($cred['consumed_at'] ?? null) !== null) {
                $failed = true;
            } elseif (($cred['expires_at'] ?? null) !== null
                && $now >= BridgeCommon::num($cred['expires_at'])) {
                $failed = true;
            } elseif (($cred['locked_until'] ?? null) !== null
                && $now < BridgeCommon::num($cred['locked_until'])) {
                $failed = true;
            } elseif (BridgeCommon::nfc($inp['secret'] ?? null) !== BridgeCommon::nfc($cred['secret'] ?? null)) {
                $cred['failed_attempts'] = (int) BridgeCommon::num($cred['failed_attempts'] ?? 0) + 1;
                if (BridgeCommon::num($cred['failed_attempts']) >= BridgeCommon::num($maxAttempts)) {
                    $cred['locked_until'] = $now + $lockoutMs;
                }
                $failed = true;
            }
            if ($failed) {
                $env = self::verificationFailed();
                $this->stepEnvelopes[] = $env;
                $this->resultsWords[] = 'verification_failed';
                $this->authOutcomes[] = [$inp['secret'] ?? null, 'failed', $env];
                $this->result['verifier_upgraded'] = false;
            } else {
                $cred['failed_attempts'] = 0;
                $cred['locked_until'] = null;
                $cred['last_used_at'] = $now;
                if ($floor !== null && self::belowFloor($cred, $floor)) {
                    $this->applyFloor($cred, $floor);
                    $this->result['verifier_upgraded'] = true;
                } else {
                    $this->result['verifier_upgraded'] = false;
                }
                $newSess = $this->issueSession($target['id'], $now, $ttl);
                $this->issued += 1;
                if ($idemNs !== null) {
                    $this->world['idem'][$idemNs] = [$bodyFp, (int) BridgeCommon::num($newSess['id']), $now];
                }
                $this->resultsWords[] = 'success';
                $this->authOutcomes[] = [$inp['secret'] ?? null, 'success', null];
            }
            if ($cred !== null) {
                unset($cred);
            }
        } elseif ($op === 'presentSession') {
            $sess = $this->world['sessions'][$step['session'] ?? ''] ?? null;
            $env = null;
            if ($sess === null
                || ($sess['revoked_at'] ?? null) !== null
                || $now >= BridgeCommon::num($sess['expires_at'] ?? null)) {
                $env = self::sessionInvalid();
                if ($sess !== null && ($sess['revoked_reason'] ?? null) === 'rotation') {
                    $this->revokeSuccessorChain((int) BridgeCommon::num($sess['id']), $now);
                    $this->result['after_reuse'] = $this->buildAfterReuse($sess, $env);
                }
            }
            if ($env !== null) {
                $this->stepEnvelopes[] = $env;
            }
            $this->result['present_result'] = $env !== null
                ? ['error' => $env]
                : ['session' => $step['session'] ?? null];
        } elseif ($op === 'revokeSession') {
            $sess = &$this->world['sessions'][$step['session'] ?? ''];
            if ($sess !== null) {
                $expRev = $step['expectedRevision'] ?? null;
                if ($expRev !== null && ! BridgeCommon::validExpectedRevision($expRev)) {
                    $env = BridgeCommon::envelope('auth.invalid_input', 'validation', 'The expected revision must be an integer.');
                    $this->stepEnvelopes[] = $env;
                    $this->result['revoke_result'] = ['error' => $env];
                } elseif ($expRev !== null && $expRev !== ($sess['revision'] ?? 1)) {
                    $env = BridgeCommon::envelope('auth.stale_revision', 'conflict', 'The session has changed; re-read and retry.');
                    $this->stepEnvelopes[] = $env;
                    $this->result['revoke_result'] = ['error' => $env];
                } else {
                    $sess['revoked_at'] = $now;
                    $sess['revoked_reason'] = $step['reason'] ?? null;
                    $sess['revision'] = (int) BridgeCommon::num($sess['revision'] ?? 1) + 1;
                    $this->result['after_revoke'] = $sess;
                }
            }
            unset($sess);
        } elseif ($op === 'revokeAllSessions') {
            $targetId = $step['principal'] ?? null;
            $count = 0;
            foreach ($this->world['sessions'] as &$s2) {
                if (($s2['user_id'] ?? null) !== $targetId) {
                    continue;
                }
                if (($s2['revoked_at'] ?? null) !== null) {
                    continue;
                }
                if ($now >= BridgeCommon::num($s2['expires_at'] ?? null)) {
                    continue;
                }
                $s2['revoked_at'] = $now;
                $s2['revoked_reason'] = $step['reason'] ?? null;
                $s2['revision'] = (int) BridgeCommon::num($s2['revision'] ?? 1) + 1;
                $count += 1;
            }
            unset($s2);
            if (! isset($this->result['bulk_revokes'])) {
                $this->result['bulk_revokes'] = [];
            }
            $this->result['bulk_revokes'][] = ['revoked_count' => $count];
        } elseif ($op === 'refreshSession') {
            $old = $this->world['sessions'][$step['session'] ?? ''] ?? null;
            if ($old !== null
                && ($old['revoked_reason'] ?? null) === 'rotation'
                && ($old['revoked_at'] ?? null) !== null) {
                $this->revokeSuccessorChain((int) BridgeCommon::num($old['id']), $now);
                $env = self::sessionInvalid();
                $this->stepEnvelopes[] = $env;
                $this->result['after_reuse'] = $this->buildAfterReuse($old, $env);
            } elseif ($old === null
                || ($old['revoked_at'] ?? null) !== null
                || $now >= BridgeCommon::num($old['expires_at'] ?? null)) {
                $env = self::sessionInvalid();
                $this->stepEnvelopes[] = $env;
                $this->result['refresh_result'] = ['error' => $env];
            } else {
                $nw = $this->issueSession($old['user_id'] ?? null, $now, $ttl, $old['id']);
                $this->issued += 1;
                $oldRef = &$this->world['sessions'][$old['id']];
                $oldRef['revoked_at'] = $now;
                $oldRef['revoked_reason'] = 'rotation';
                $oldAfter = $oldRef;
                unset($oldRef);
                $this->result['after_refresh'] = [
                    'session_'.$old['id'] => $oldAfter,
                    'session_'.$nw['id'] => $nw,
                ];
            }
        } elseif ($op === 'changeCredential') {
            $inpPresent = property_exists($stepObj, 'input');
            $inpRaw = $inpPresent ? $step['input'] : [];
            $recoveryForm = BridgeCommon::pyBool($step['recovery'] ?? null);
            $performing = $step['session'] ?? null;
            $perfSess = $performing !== null
                ? ($this->world['sessions'][$performing] ?? null)
                : null;
            $authorised = $recoveryForm
                ? $this->recoveryAuthorised()
                : $perfSess !== null
                    && ($perfSess['revoked_at'] ?? null) === null
                    && $now < BridgeCommon::num($perfSess['expires_at'] ?? null);
            if (! $authorised) {
                $env = self::sessionInvalid();
                $this->stepEnvelopes[] = $env;
                $this->result['change_result'] = ['error' => $env];

                return;
            }
            $expRev = $step['expectedRevision'] ?? null;
            if ($expRev !== null && ! BridgeCommon::validExpectedRevision($expRev)) {
                $env = BridgeCommon::envelope('auth.invalid_input', 'validation', 'The expected revision must be an integer.');
                $this->stepEnvelopes[] = $env;
                $this->result['change_result'] = ['error' => $env];

                return;
            }
            if ($expRev !== null && $this->world['credential'] !== null
                && $expRev !== ($this->world['credential']['revision'] ?? 1)) {
                $env = BridgeCommon::envelope('auth.stale_revision', 'conflict', 'The credential has changed; re-read and retry.');
                $this->stepEnvelopes[] = $env;
                $this->result['change_result'] = ['error' => $env];

                return;
            }
            if ($inpPresent && ! ($stepObj->input instanceof stdClass)) {
                $env = BridgeCommon::validation('auth.invalid_input', 'The request body must be a JSON object.');
                $this->stepEnvelopes[] = $env;
                $this->result['change_result'] = ['error' => $env];

                return;
            }
            $inp = is_array($inpRaw) ? $inpRaw : [];
            if ($this->world['credential'] !== null) {
                if (! is_string($inp['secret'] ?? null)) {
                    $env = BridgeCommon::validation('auth.invalid_input', 'That input is not valid for this operation.');
                    $this->stepEnvelopes[] = $env;
                    $this->result['change_result'] = ['error' => $env];

                    return;
                }
                $cred = &$this->world['credential'];
                $cred['secret'] = BridgeCommon::nfc($inp['secret']);
                $cred['revision'] = (int) BridgeCommon::num($cred['revision'] ?? 1) + 1;
                if (BridgeCommon::pyBool($inp['kind'] ?? null)) {
                    $cred['kind'] = $inp['kind'];
                }
                if ($floor !== null) {
                    $this->applyFloor($cred, $floor);
                } else {
                    $this->recordVerifier($cred);
                }
                unset($cred);
            }
            if ($recoveryForm) {
                $this->world['recovery_used'] = true;
            }
            $principalId = $principal !== null ? ($principal['id'] ?? null) : null;
            foreach ($this->world['sessions'] as &$s) {
                if (($s['user_id'] ?? null) === $principalId
                    && ($recoveryForm || ($s['id'] ?? null) !== $performing)
                    && ($s['revoked_at'] ?? null) === null) {
                    $s['revoked_at'] = $now;
                    $s['revoked_reason'] = 'credential_change';
                }
            }
            unset($s);
            if (! BridgeCommon::pyBool($inp['retain_tokens'] ?? null)) {
                foreach ($this->world['tokens'] as &$t) {
                    if (($t['user_id'] ?? null) === $principalId
                        && ($t['revoked_at'] ?? null) === null) {
                        $t['revoked_at'] = $now;
                        $t['revoked_reason'] = 'credential_change';
                    }
                }
                unset($t);
            }
        } elseif ($op === 'issueApiToken') {
            $idemKeyRaw = $step['idempotencyKey'] ?? null;
            if ($idemKeyRaw !== null && ! BridgeCommon::validIdemKey($idemKeyRaw)) {
                $err = BridgeCommon::validation(
                    'auth.invalid_input',
                    'That idempotency key is not valid for this operation.'
                );
                $this->stepEnvelopes[] = $err;
                $this->result['result'] = ['error' => $err];

                return;
            }
            $presenter = $step['actor'] ?? null;
            if (! BridgeCommon::pyBool($presenter)) {
                $pid = $principal !== null ? ($principal['id'] ?? null) : null;
                $presenter = $pid !== null ? 'principal:'.$pid : 'anonymous';
            }
            $idemNs = $idemKeyRaw !== null
                ? BridgeCommon::idemKey('auth', $presenter, $op, $idemKeyRaw)
                : null;
            $inpPresent = property_exists($stepObj, 'input');
            $bodyFp = BridgeCommon::bodyFingerprint(
                ! $inpPresent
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
                    $this->result['result'] = ['id' => $oldId, 'status' => 'issued'];
                } else {
                    $err = BridgeCommon::conflict(
                        'auth.idempotency_conflict',
                        'That idempotency key was already used with a different request.'
                    );
                    $this->stepEnvelopes[] = $err;
                    $this->result['result'] = ['error' => $err];
                }
            } elseif (! in_array('api-tokens', $capabilities, true)) {
                $this->result['result'] = ['capability' => 'api-tokens', 'status' => 'capability_absent'];
                $this->result['writes'] = 0;
            } else {
                if ($inpPresent && ! ($stepObj->input instanceof stdClass)) {
                    $err = BridgeCommon::validation(
                        'auth.invalid_input',
                        'The request body must be a JSON object.'
                    );
                    $this->stepEnvelopes[] = $err;
                    $this->result['result'] = ['error' => $err];

                    return;
                }
                $inp = $inpPresent ? $step['input'] : [];
                $tid = BridgeCommon::nextId(array_values($this->world['tokens']));
                $this->world['tokens'][$tid] = [
                    'id' => $tid,
                    'user_id' => $principal !== null ? ($principal['id'] ?? null) : null,
                    'label' => is_array($inp) ? ($inp['label'] ?? null) : null,
                    'revoked_at' => null,
                    'revoked_reason' => null,
                    'expires_at' => null,
                    'revision' => 1,
                ];
                $this->issued += 1;
                if ($idemNs !== null) {
                    $this->world['idem'][$idemNs] = [$bodyFp, $tid, $now];
                }
                $this->result['result'] = ['id' => $tid, 'status' => 'issued'];
            }
        } elseif ($op === 'presentApiToken') {
            $tok = $this->world['tokens'][$step['token'] ?? ''] ?? null;
            $valid = $tok !== null
                && ($tok['revoked_at'] ?? null) === null
                && (($tok['expires_at'] ?? null) === null
                    || $now < BridgeCommon::num($tok['expires_at']))
                && $principal !== null
                && ($principal['status'] ?? null) === 'active';
            $this->result['present_token_result'] = ['valid' => $valid];
        } elseif ($op === 'revokeApiToken') {
            $tok = &$this->world['tokens'][$step['token'] ?? ''];
            if ($tok !== null) {
                $expRev = $step['expectedRevision'] ?? null;
                if ($expRev !== null && ! BridgeCommon::validExpectedRevision($expRev)) {
                    $env = BridgeCommon::envelope('auth.invalid_input', 'validation', 'The expected revision must be an integer.');
                    $this->stepEnvelopes[] = $env;
                    $this->result['revoke_token_result'] = ['error' => $env];
                } elseif ($expRev !== null && $expRev !== ($tok['revision'] ?? 1)) {
                    $env = BridgeCommon::envelope('auth.stale_revision', 'conflict', 'The token has changed; re-read and retry.');
                    $this->stepEnvelopes[] = $env;
                    $this->result['revoke_token_result'] = ['error' => $env];
                } else {
                    $tok['revoked_at'] = $now;
                    $tok['revoked_reason'] = ! empty($step['reason']) ? $step['reason'] : 'revoked';
                    $tok['revision'] = (int) BridgeCommon::num($tok['revision'] ?? 1) + 1;
                    $this->result['after_revoke_token'] = $tok;
                }
            }
            unset($tok);
        } elseif ($op === 'consumeRecoveryCode') {
            $consumed = false;
            $rc = &$this->world['recovery_cred'];
            if ($rc !== null
                && ($rc['consumed_at'] ?? null) === null
                && (($rc['expires_at'] ?? null) === null
                    || $now < BridgeCommon::num($rc['expires_at']))) {
                $rc['consumed_at'] = $now;
                $consumed = true;
            }
            unset($rc);
            $this->result['recovery_result'] = ['consumed' => $consumed];
        } else {
            throw new \RuntimeException('unknown auth op: '.json_encode($op));
        }
    }

    // ------------------------------------------------------ assembly

    private function assemble(BridgeClock $clock): array
    {
        $result = $this->result;
        $now = $clock->now;
        $sessions = $this->world['sessions'];
        $tokens = $this->world['tokens'];
        $sessionIds = array_keys($sessions);
        sort($sessionIds, SORT_NUMERIC);
        if (count($sessionIds) > 0) {
            $result['session'] = $sessions[$sessionIds[0]];
        }
        $recoveryCred = $this->world['recovery_cred'];
        if ($recoveryCred !== null) {
            $result['recovery_credential'] = [
                'consumed_at' => $recoveryCred['consumed_at'] ?? null,
            ];
        }
        $credential = $this->world['credential'];
        if ($credential !== null) {
            $pub = [];
            foreach ($credential as $k => $v) {
                if ($k !== 'secret') {
                    // An empty params map is a JSON object in the
                    // oracle's result, not a list — keep it one.
                    $pub[$k] = ($k === 'verifier_params' && $v === []) ? new JObj([]) : $v;
                }
            }
            $result['credential'] = $pub;
            $result['final_credential'] = [
                'failed_attempts' => $credential['failed_attempts'] ?? null,
                'locked_until' => $credential['locked_until'] ?? null,
            ];
        }
        $result['sessions_total'] = count($sessions);
        $result['sessions_total_after'] = count($sessions);
        $result['tokens_issued'] = $this->issued;
        $result['api_tokens_total'] = count($tokens);
        $active = 0;
        foreach ($tokens as $t) {
            if (($t['revoked_at'] ?? null) === null
                && (($t['expires_at'] ?? null) === null
                    || $now < BridgeCommon::num($t['expires_at']))) {
                $active += 1;
            }
        }
        $result['api_tokens_active'] = $active;
        foreach ($tokens as $t) {
            $result['api_token_'.$t['id']] = $t;
        }
        foreach ($sessions as $s) {
            if (($s['revoked_at'] ?? null) !== null) {
                $result['session_'.$s['id']] = [
                    'revoked_at' => $s['revoked_at'],
                    'revoked_reason' => $s['revoked_reason'] ?? null,
                ];
            } else {
                $result['session_'.$s['id']] = $this->sessionStatus($s, $now);
            }
        }
        if (count($this->stepEnvelopes) > 0) {
            $result['error'] = $this->stepEnvelopes[count($this->stepEnvelopes) - 1];
            $identical = true;
            foreach ($this->stepEnvelopes as $e) {
                if (! BridgeCommon::deepEqual($e, $this->stepEnvelopes[0])) {
                    $identical = false;
                    break;
                }
            }
            $result['envelopes_identical'] = $identical;
        }
        $result['error_envelope'] = count($this->stepEnvelopes) > 0;
        $result['results'] = $this->resultsWords;
        $result['session_unchanged'] = BridgeCommon::deepEqual($sessions, $this->sessionsBefore);
        if ($credential !== null) {
            $finalSecret = $credential['secret'] ?? null;
            foreach ($this->authOutcomes as [$secretTried, $outcome, $env]) {
                if (BridgeCommon::deepEqual($secretTried, $finalSecret)) {
                    $result['new_secret_result'] = $outcome === 'success' ? 'success' : ['error' => $env];
                } else {
                    $result['old_secret_result'] = $env !== null ? ['error' => $env] : 'success';
                }
            }
        }
        if (isset($result['replay_result'])) {
            $keys = array_keys($result['replay_result']);
            sort($keys, SORT_STRING);
            $result['replay_result_keys'] = $keys;
        }
        if (isset($result['result'])) {
            $keys = array_keys($result['result']);
            sort($keys, SORT_STRING);
            $result['issue_result_keys'] = $keys;
        }

        return $result;
    }
}
