<?php

/**
 * SelfserviceBridge — the Selfservice profile of the
 * LaraSlice conformance bridge: a faithful PHP port of
 * run_selfservice in the standard's reference runtime
 * (reference_runtime.py). P-SELFSERVICE: the front door —
 * pre-principal registration, uniform responses,
 * verification-gated activation, C4 replay, expiry.
 * Principals persist in bridge_principals, idempotency
 * records in bridge_idem; tokens and counters ride in the
 * meta store.
 */

declare(strict_types=1);

namespace LaraSlice\Bridge;

use stdClass;

final class SelfserviceBridge
{
    /** @var array<string, mixed> */
    private array $world;

    private $persist;

    public function run(array $vector, stdClass $vectorObj, callable $persist): array
    {
        $this->persist = $persist;
        $given = $vector['given'] ?? [];
        $clock = new BridgeClock(is_array($given) ? $given : []);
        $floorAlg = $given['floor_alg'] ?? 'argon2id';
        $pendingTtl = $given['pending_ttl_ms'] ?? 86400000;
        $tokenTtl = $given['token_ttl_ms'] ?? 3600000;
        $idemTtl = $given['declared_idempotency_ttl_ms'] ?? null;

        $principals = [];   // normalised identifier -> row
        $nextId = 1;
        foreach (($given['existing_principals'] ?? []) as $row) {
            $pid = $nextId++;
            $principals[self::normId((string) $row['identifier'])] = [
                'id' => $pid,
                'identifier' => $row['identifier'],
                'status' => $row['status'] ?? 'active',
                'credential_alg' => $row['credential_alg'] ?? $floorAlg,
                'created_ms' => 0,
            ];
        }
        $this->world = [
            'principals' => $principals,
            'tokens' => [],
            'audit' => [],
            'idem' => [],
            'next_id' => $nextId,
            'token_seq' => 0,
            'last_now' => $given['clock_fixed_ms'] ?? 0,
        ];
        $this->world = ($this->persist)($this->world);

        $result = [
            'register_outcomes' => [],
            'verify_outcomes' => [],
            'login_outcomes' => [],
            'resend_outcomes' => [],
        ];
        $firstError = null;
        $noteError = function (array $err) use (&$firstError): void {
            if ($firstError === null) {
                $firstError = $err;
            }
        };

        foreach (($given['steps'] ?? []) as $step) {
            $now = $clock->step($step);
            $this->world['last_now'] = $now;
            $op = $step['op'] ?? null;
            if ($op === 'register') {
                $this->doRegister($step, $now, $floorAlg, $tokenTtl, $idemTtl, $result, $noteError);
            } elseif ($op === 'resend') {
                $ident = self::normId((string) ($step['identifier'] ?? ''));
                $row = $this->world['principals'][$ident] ?? null;
                if ($row !== null && ($row['status'] ?? null) === 'invited') {
                    $this->world['token_seq']++;
                    $this->world['tokens'][$row['id']] = [
                        'value' => 'tok-'.$this->world['token_seq'],
                        'expires_ms' => BridgeCommon::num($now) + BridgeCommon::num($tokenTtl),
                        'consumed' => false,
                    ];
                }
                $result['resend_outcomes'][] = ['response' => 'uniform'];
            } elseif ($op === 'verify') {
                $ident = self::normId((string) ($step['identifier'] ?? ''));
                $row = $this->world['principals'][$ident] ?? null;
                $ok = false;
                if ($row !== null && ($row['status'] ?? null) === 'invited') {
                    $tok = $this->world['tokens'][$row['id']] ?? null;
                    if ($tok !== null && empty($tok['consumed'])
                        && ($tok['value'] ?? null) === ($step['token'] ?? null)
                        && BridgeCommon::num($now) < BridgeCommon::num($tok['expires_ms'])) {
                        $ok = true;
                        $tok['consumed'] = true;
                        $this->world['tokens'][$row['id']] = $tok;
                        $row['status'] = 'active';
                        $this->world['principals'][$ident] = $row;
                        $this->world['audit'][] = ['action' => 'selfservice.verify', 'actor' => 'anonymous', 'subject' => $row['id']];
                    }
                }
                $result['verify_outcomes'][] = ['status' => $ok ? 'verified' : 'rejected'];
            } elseif ($op === 'login') {
                $ident = self::normId((string) ($step['identifier'] ?? ''));
                $row = $this->world['principals'][$ident] ?? null;
                $ok = $row !== null && ($row['status'] ?? null) === 'active';
                $result['login_outcomes'][] = ['session' => $ok];
            } elseif ($op === 'sweepExpired') {
                foreach ($this->world['principals'] as $ident => $row) {
                    if (($row['status'] ?? null) === 'invited'
                        && BridgeCommon::num($now) >= BridgeCommon::num($row['created_ms']) + BridgeCommon::num($pendingTtl)) {
                        unset($this->world['tokens'][$row['id']]);
                        unset($this->world['principals'][$ident]);
                        $this->world['audit'][] = [
                            'action' => 'selfservice.expired',
                            'actor' => 'system:retention',
                            'subject' => $row['id'],
                            'tombstone' => true,
                        ];
                    }
                }
            } else {
                throw new \RuntimeException('unsupported selfservice step: '.json_encode($step));
            }
            $this->world = ($this->persist)($this->world);
        }

        // snapshot()
        $rows = array_values($this->world['principals']);
        usort($rows, fn ($a, $b) => BridgeCommon::num($a['id']) <=> BridgeCommon::num($b['id']));
        $result['principals'] = array_map(fn ($r) => [
            'credential_alg' => $r['credential_alg'],
            'id' => $r['id'],
            'identifier' => $r['identifier'],
            'status' => $r['status'],
        ], $rows);
        $result['principals_total'] = count($rows);
        $result['audit'] = $this->world['audit'];
        $live = 0;
        foreach ($this->world['tokens'] as $t) {
            if (empty($t['consumed']) && BridgeCommon::num($this->world['last_now']) < BridgeCommon::num($t['expires_ms'])) {
                $live++;
            }
        }
        $result['tokens_active'] = $live;
        if ($firstError !== null) {
            $result['error'] = $firstError;
        }

        return $result;
    }

    private function doRegister(array $step, $now, $floorAlg, $tokenTtl, $idemTtl, array &$result, callable $noteError): void
    {
        $ident = self::normId((string) ($step['identifier'] ?? ''));
        $key = $step['idempotency_key'] ?? null;
        if ($key !== null && ! BridgeCommon::validIdemKey($key)) {
            $err = BridgeCommon::validation('selfservice.invalid_input', 'That idempotency key is not valid for this operation.');
            $noteError($err);
            $result['register_outcomes'][] = ['error' => $err, 'response' => 'rejected'];

            return;
        }
        $fingerprint = BridgeCommon::bodyFingerprint(new JObj([
            'credential_alg' => $step['credential_alg'] ?? $floorAlg,
            'identifier' => $ident,
        ]), false);
        $idemNs = $key !== null ? BridgeCommon::idemKey('selfservice', 'anonymous', 'register', $key) : null;
        if ($idemNs !== null && isset($this->world['idem'][$idemNs])
            && $idemTtl !== null
            && BridgeCommon::num($now) > BridgeCommon::num($this->world['idem'][$idemNs][1]) + BridgeCommon::num($idemTtl)) {
            unset($this->world['idem'][$idemNs]);
        }
        if ($idemNs !== null && isset($this->world['idem'][$idemNs])) {
            if ($this->world['idem'][$idemNs][0] === $fingerprint) {
                $result['register_outcomes'][] = ['response' => 'uniform'];

                return;
            }
            $err = BridgeCommon::conflict('selfservice.idempotency_conflict', 'That idempotency key was used with a different registration.');
            $noteError($err);
            $result['register_outcomes'][] = ['error' => $err, 'response' => 'conflict'];

            return;
        }
        if (($step['credential_alg'] ?? $floorAlg) !== $floorAlg) {
            $err = BridgeCommon::validation('selfservice.credential_below_floor', 'That credential does not meet the floor.');
            $noteError($err);
            $result['register_outcomes'][] = ['error' => $err, 'response' => 'rejected'];

            return;
        }
        if ($idemNs !== null) {
            $this->world['idem'][$idemNs] = [$fingerprint, $now];
        }
        if (isset($this->world['principals'][$ident])) {
            $row = $this->world['principals'][$ident];
            if (($row['status'] ?? null) === 'invited') {
                $row['credential_alg'] = $step['credential_alg'] ?? $floorAlg;
                $row['created_ms'] = $now;
                $this->world['principals'][$ident] = $row;
                $this->world['token_seq']++;
                $this->world['tokens'][$row['id']] = [
                    'value' => 'tok-'.$this->world['token_seq'],
                    'expires_ms' => BridgeCommon::num($now) + BridgeCommon::num($tokenTtl),
                    'consumed' => false,
                ];
                $this->world['audit'][] = ['action' => 'selfservice.register', 'actor' => 'anonymous', 'subject' => $row['id']];
            }
            $result['register_outcomes'][] = ['response' => 'uniform'];

            return;
        }
        $pid = $this->world['next_id'];
        $this->world['next_id']++;
        $this->world['principals'][$ident] = [
            'id' => $pid,
            'identifier' => $step['identifier'] ?? null,
            'status' => 'invited',
            'credential_alg' => $step['credential_alg'] ?? $floorAlg,
            'created_ms' => $now,
        ];
        $this->world['token_seq']++;
        $this->world['tokens'][$pid] = [
            'value' => 'tok-'.$this->world['token_seq'],
            'expires_ms' => BridgeCommon::num($now) + BridgeCommon::num($tokenTtl),
            'consumed' => false,
        ];
        $this->world['audit'][] = ['action' => 'selfservice.register', 'actor' => 'anonymous', 'subject' => $pid];
        $result['register_outcomes'][] = ['response' => 'uniform'];
    }

    /** The profile's own norm: strip + lowercase (NOT the
     * shared key normaliser). */
    private static function normId(string $identifier): string
    {
        return mb_strtolower(trim($identifier));
    }
}
