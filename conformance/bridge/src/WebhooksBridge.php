<?php

/**
 * WebhooksBridge — the Webhooks slice of the LaraSlice
 * conformance bridge: a faithful PHP port of run_webhooks in
 * the standard's reference runtime (reference_runtime.py).
 * The whole world (endpoints, deliveries, principals, internal
 * signing secrets) is written through to the SQL store and
 * reloaded after seeding and after every step, so observations
 * are computed over persisted state. Observations never carry
 * the signing secret — only its SHA-256 fingerprint (WH-I1).
 */

declare(strict_types=1);

namespace LaraSlice\Bridge;

use stdClass;

final class WebhooksBridge
{
    private const EVENTS = [
        'user.created', 'user.updated', 'user.status_changed',
        'party.created', 'party.membership_granted',
        'auth.login', 'auth.login_failed', 'auth.token_issued',
        'auth.token_revoked', 'apitokens.token_issued',
        'apitokens.token_revoked', 'access.permission_changed',
        'scope.context_rejected', 'access.platform_grant',
        'export.run', 'audit.prune',
    ];

    private const BACKOFF_MS = [60000, 300000, 1500000];

    private const REPLAY_WINDOW_MS = 300000;

    /** @var array<string, mixed> */
    private array $world;

    private $persist;

    private static function ipBlocked(string $ip): bool
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return true;
        }
        if (strlen($packed) === 4) {
            $o = array_values(unpack('C*', $packed));
            if ($o[0] === 10 || $o[0] === 127 || $o[0] === 0) {
                return true;
            }
            if ($o[0] === 172 && $o[1] >= 16 && $o[1] <= 31) {
                return true;
            }
            if ($o[0] === 192 && $o[1] === 168) {
                return true;
            }
            if ($o[0] === 169 && $o[1] === 254) {
                return true;
            }
            if ($o[0] >= 224) {
                return true;
            }
            if ($o[0] === 192 && $o[1] === 0 && $o[2] === 0) {
                return true;
            }
            if ($o[0] === 198 && ($o[1] === 18 || $o[1] === 19)) {
                return true;
            }
            if ($o[0] === 198 && $o[1] === 51) {
                return true;
            }
            if ($o[0] === 203 && $o[1] === 0) {
                return true;
            }

            return false;
        }
        $lower = strtolower($ip);
        if ($lower === '::1' || $lower === '::') {
            return true;
        }
        $b = array_values(unpack('C*', $packed));
        if ($b[0] === 0xFE && ($b[1] & 0xC0) === 0x80) {
            return true;
        }
        if (($b[0] & 0xFE) === 0xFC) {
            return true;
        }
        if ($b[0] === 0xFF) {
            return true;
        }

        return false;
    }

    /** @return string[] */
    private static function resolveHost(string $host, array $dns): array
    {
        if ($host === 'localhost') {
            return ['127.0.0.1'];
        }
        if (@inet_pton($host) !== false) {
            return [$host];
        }
        if (isset($dns[$host])) {
            return array_values($dns[$host]);
        }

        return ['93.184.216.34'];
    }

    private static function ssrfError($url, array $dns, bool $allowLocal): ?array
    {
        if (! is_string($url) || $url === '') {
            return BridgeCommon::validation('webhooks.invalid_input', 'That input is not valid for this operation.');
        }
        $parts = parse_url($url);
        if ($parts === false || empty($parts['host']) || empty($parts['scheme'])) {
            return BridgeCommon::validation('webhooks.invalid_input', 'That input is not valid for this operation.');
        }
        $host = trim($parts['host'], '[]');
        $ips = self::resolveHost($host, $dns);
        if ($parts['scheme'] === 'http') {
            $allLoop = true;
            foreach ($ips as $ip) {
                $isLoop = str_starts_with($ip, '127.') || strtolower($ip) === '::1';
                if (! $isLoop) {
                    $allLoop = false;
                }
            }
            if ($allowLocal && $allLoop) {
                return null;
            }

            return BridgeCommon::validation('webhooks.insecure_scheme', 'Webhook URLs must use https.');
        }
        if ($parts['scheme'] !== 'https') {
            return BridgeCommon::validation('webhooks.invalid_input', 'That input is not valid for this operation.');
        }
        foreach ($ips as $ip) {
            if (self::ipBlocked($ip)) {
                return BridgeCommon::validation('webhooks.ssrf_rejected', 'That URL resolves to a non-public address.');
            }
        }

        return null;
    }

    public function run(array $vector, stdClass $vectorObj, callable $persist): array
    {
        $this->persist = $persist;
        $given = $vector['given'] ?? [];
        $clock = new BridgeClock(is_array($given) ? $given : []);

        $principals = [];
        foreach (($given['principals'] ?? []) as $row) {
            $principals[$row['id']] = $row;
        }
        $actors = $given['actors'] ?? [];
        $dns = $given['dns'] ?? [];
        $allowLocal = ! empty($given['allow_insecure_local']);
        $maxAttempts = $given['max_attempts'] ?? 5;

        $endpoints = [];
        $secrets = [];
        $deliveries = [];

        $this->world = ($this->persist)(['endpoints' => $endpoints, 'deliveries' => $deliveries, 'principals' => $principals, 'secrets' => $secrets]);
        $sync = function () use (&$endpoints, &$deliveries, &$principals, &$secrets): void {
            $this->world = ($this->persist)(['endpoints' => $endpoints, 'deliveries' => $deliveries, 'principals' => $principals, 'secrets' => $secrets]);
            $endpoints = $this->world['endpoints'];
            $deliveries = $this->world['deliveries'];
            $principals = $this->world['principals'];
            $secrets = $this->world['secrets'];
        };

        $writes = 0;
        $firstError = null;
        $subjectEp = null;
        $subjectDl = null;
        $registerResult = null;
        $dispatchResult = null;
        $signatureResult = null;

        $fail = function (array $err) use (&$firstError): void {
            if ($firstError === null) {
                $firstError = $err;
            }
        };
        $privileged = function ($actor) use ($actors): bool {
            if (is_string($actor) && str_starts_with($actor, 'system:')) {
                return true;
            }

            return ! empty(($actors[$actor] ?? [])['privileged']);
        };
        $actorPrincipal = static function ($actor) {
            if (is_string($actor) && str_starts_with($actor, 'principal:')) {
                $t = substr($actor, strlen('principal:'));

                return ctype_digit($t) ? (int) $t : $t;
            }

            return null;
        };

        foreach (($given['steps'] ?? []) as $step) {
            $now = $clock->step($step);
            $op = $step['op'] ?? null;
            $actor = $step['actor'] ?? null;

            if ($op === 'registerEndpoint') {
                if (! BridgeCommon::validActorForm($actor)) {
                    $fail(BridgeCommon::envelope('actor.unresolvable', 'unauthenticated', "The operation's actor cannot be resolved."));
                    $sync();

                    continue;
                }
                $inp = $step['input'] ?? [];
                $targetId = is_array($inp) ? ($inp['principal'] ?? null) : null;
                $target = ($targetId !== null && isset($principals[$targetId])) ? $principals[$targetId] : null;
                if ($target === null) {
                    $err = BridgeCommon::envelope('webhooks.principal_not_found', 'not-found', 'That principal does not exist.');
                    $fail($err);
                    $registerResult = ['error' => $err];
                    $sync();

                    continue;
                }
                if (($target['status'] ?? null) !== 'active') {
                    $err = BridgeCommon::conflict('webhooks.principal_not_active', 'Endpoints can be registered only to an active principal.');
                    $fail($err);
                    $registerResult = ['error' => $err];
                    $sync();

                    continue;
                }
                if (! $privileged($actor) && $actorPrincipal($actor) !== $targetId) {
                    $err = BridgeCommon::envelope('webhooks.forbidden', 'forbidden', 'That actor may not register endpoints for another principal.');
                    $fail($err);
                    $registerResult = ['error' => $err];
                    $sync();

                    continue;
                }
                $events = $inp['events'] ?? null;
                $secret = $inp['secret'] ?? null;
                if (! is_array($events) || $events === [] || ! is_string($secret) || $secret === '') {
                    $err = BridgeCommon::validation('webhooks.invalid_input', 'That input is not valid for this operation.');
                    $fail($err);
                    $registerResult = ['error' => $err];
                    $sync();

                    continue;
                }
                $unknown = false;
                foreach ($events as $e) {
                    if (! in_array($e, self::EVENTS, true)) {
                        $unknown = true;
                        break;
                    }
                }
                if ($unknown) {
                    $err = BridgeCommon::validation('webhooks.unknown_event', 'That event is not in the catalogue.');
                    $fail($err);
                    $registerResult = ['error' => $err];
                    $sync();

                    continue;
                }
                $err = self::ssrfError($inp['url'] ?? null, $dns, $allowLocal);
                if ($err !== null) {
                    $fail($err);
                    $registerResult = ['error' => $err];
                    $sync();

                    continue;
                }
                $eid = BridgeCommon::nextId(array_values($endpoints));
                $endpoints[$eid] = ['id' => $eid, 'user_id' => $targetId, 'url' => $inp['url'],
                    'events' => implode(' ', $events), 'secret_hash' => hash('sha256', $secret),
                    'status' => 'active', 'revision' => 1, 'created_at' => $now, 'created_by' => $actor,
                    'updated_at' => $now, 'updated_by' => $actor];
                $secrets[$eid] = $secret;
                $writes++;
                $subjectEp = $eid;
                $registerResult = ['id' => $eid, 'status' => 'registered'];
            } elseif ($op === 'disableEndpoint') {
                if (! BridgeCommon::validActorForm($actor)) {
                    $fail(BridgeCommon::envelope('actor.unresolvable', 'unauthenticated', "The operation's actor cannot be resolved."));
                    $sync();

                    continue;
                }
                $epId = $step['endpoint'] ?? null;
                $ep = ($epId !== null && isset($endpoints[$epId])) ? $endpoints[$epId] : null;
                if ($ep === null) {
                    $fail(BridgeCommon::envelope('webhooks.not_found', 'not-found', 'That endpoint does not exist.'));
                    $sync();

                    continue;
                }
                $subjectEp = $ep['id'];
                if (! $privileged($actor) && $actorPrincipal($actor) !== $ep['user_id']) {
                    $fail(BridgeCommon::envelope('webhooks.forbidden', 'forbidden', 'That actor may not manage this endpoint.'));
                    $sync();

                    continue;
                }
                $exp = $step['expectedRevision'] ?? null;
                if ($exp !== null && ! BridgeCommon::validExpectedRevision($exp)) {
                    $fail(BridgeCommon::validation('webhooks.invalid_input', 'The expected revision must be an integer.'));
                    $sync();

                    continue;
                }
                if ($exp !== null && $exp !== $ep['revision']) {
                    $fail(BridgeCommon::conflict('webhooks.stale_revision', 'The endpoint has changed; re-read and retry.'));
                    $sync();

                    continue;
                }
                $endpoints[$ep['id']]['status'] = 'disabled';
                $endpoints[$ep['id']]['revision'] = $ep['revision'] + 1;
                $endpoints[$ep['id']]['updated_at'] = $now;
                $endpoints[$ep['id']]['updated_by'] = $actor;
                $writes++;
            } elseif ($op === 'dispatchEvent') {
                if (! BridgeCommon::validActorForm($actor)) {
                    $fail(BridgeCommon::envelope('actor.unresolvable', 'unauthenticated', "The operation's actor cannot be resolved."));
                    $sync();

                    continue;
                }
                $inp = $step['input'] ?? [];
                $idemKey = $step['idempotencyKey'] ?? null;
                if ($idemKey !== null && ! BridgeCommon::validIdemKey($idemKey)) {
                    $err = BridgeCommon::validation('webhooks.invalid_input', 'That idempotency key is not valid for this operation.');
                    $fail($err);
                    $dispatchResult = ['error' => $err];
                    $sync();

                    continue;
                }
                $event = is_array($inp) ? ($inp['event'] ?? null) : null;
                $payload = is_array($inp) ? ($inp['payload'] ?? null) : null;
                if (! in_array($event, self::EVENTS, true)) {
                    $err = BridgeCommon::validation('webhooks.unknown_event', 'That event is not in the catalogue.');
                    $fail($err);
                    $dispatchResult = ['error' => $err];
                    $sync();

                    continue;
                }
                if (! is_string($payload)) {
                    $err = BridgeCommon::validation('webhooks.invalid_input', 'That input is not valid for this operation.');
                    $fail($err);
                    $dispatchResult = ['error' => $err];
                    $sync();

                    continue;
                }
                $created = 0;
                $ids = [];
                $conflictHit = false;
                $sorted = $endpoints;
                ksort($sorted);
                foreach ($sorted as $ep) {
                    if (($ep['status'] ?? null) !== 'active') {
                        continue;
                    }
                    if (! in_array($event, explode(' ', (string) ($ep['events'] ?? '')), true)) {
                        continue;
                    }
                    $owner = $principals[$ep['user_id']] ?? null;
                    if ($owner === null || ($owner['status'] ?? null) !== 'active') {
                        continue;
                    }
                    $existing = null;
                    if ($idemKey !== null) {
                        foreach ($deliveries as $d) {
                            if ($d['endpoint_id'] === $ep['id'] && ($d['idempotency_key'] ?? null) === $idemKey) {
                                $existing = $d;
                                break;
                            }
                        }
                    }
                    if ($existing !== null) {
                        if ($existing['event'] === $event && $existing['payload'] === $payload) {
                            $ids[] = $existing['id'];
                            $subjectDl = $existing['id'];

                            continue;
                        }
                        $err = BridgeCommon::conflict('webhooks.idempotency_conflict', 'That idempotency key was already used with a different request.');
                        $fail($err);
                        $dispatchResult = ['error' => $err];
                        $conflictHit = true;
                        break;
                    }
                    $did = BridgeCommon::nextId(array_values($deliveries));
                    $secret = (string) ($secrets[$ep['id']] ?? '');
                    $sig = hash_hmac('sha256', $now.'.'.$payload, $secret);
                    $deliveries[$did] = ['id' => $did, 'endpoint_id' => $ep['id'], 'event' => $event,
                        'payload' => $payload, 'idempotency_key' => $idemKey, 'status' => 'pending',
                        'attempts' => 0, 'next_attempt_at' => null, 'response_code' => null,
                        'response_excerpt' => null, 'signature' => $sig, 'signature_timestamp' => $now,
                        'revision' => 1, 'created_at' => $now, 'created_by' => $actor,
                        'updated_at' => $now, 'updated_by' => $actor];
                    $writes++;
                    $created++;
                    $ids[] = $did;
                    $subjectDl = $did;
                }
                if (! $conflictHit) {
                    $dispatchResult = ['created' => $created, 'delivery_ids' => $ids];
                }
            } elseif ($op === 'recordAttempt') {
                $dlId = $step['delivery'] ?? null;
                $dl = ($dlId !== null && isset($deliveries[$dlId])) ? $deliveries[$dlId] : null;
                if ($dl === null) {
                    $fail(BridgeCommon::envelope('webhooks.not_found', 'not-found', 'That delivery does not exist.'));
                    $sync();

                    continue;
                }
                $subjectDl = $dl['id'];
                if ($dl['status'] !== 'pending') {
                    $fail(BridgeCommon::conflict('webhooks.delivery_not_pending', 'That delivery is not pending.'));
                    $sync();

                    continue;
                }
                $inp = $step['input'] ?? [];
                $dl['response_code'] = $inp['response_code'] ?? null;
                $dl['response_excerpt'] = $inp['response_excerpt'] ?? null;
                $dl['updated_at'] = $now;
                $dl['updated_by'] = $actor ?: $dl['updated_by'];
                if (($inp['outcome'] ?? null) === 'success') {
                    $dl['status'] = 'delivered';
                    $dl['next_attempt_at'] = null;
                } else {
                    $dl['attempts'] = $dl['attempts'] + 1;
                    if ($dl['attempts'] >= $maxAttempts) {
                        $dl['status'] = 'dead';
                        $dl['next_attempt_at'] = null;
                    } else {
                        $idx = min($dl['attempts'] - 1, count(self::BACKOFF_MS) - 1);
                        $dl['next_attempt_at'] = $now + self::BACKOFF_MS[$idx];
                    }
                }
                $deliveries[$dl['id']] = $dl;
                $writes++;
            } elseif ($op === 'verifySignature') {
                $inp = $step['input'] ?? [];
                $ts = $inp['timestamp'] ?? null;
                $body = $inp['body'] ?? null;
                $secret = $inp['secret'] ?? null;
                $presented = $inp['signature'] ?? null;
                $expectedSig = is_int($ts) ? hash_hmac('sha256', $ts.'.'.$body, (string) $secret) : null;
                if (! is_int($ts) || abs($now - $ts) > self::REPLAY_WINDOW_MS) {
                    $err = BridgeCommon::validation('webhooks.replay_window', 'That signature is outside the replay window.');
                    $fail($err);
                    $signatureResult = ['valid' => false];
                } elseif ($presented === null || $expectedSig === null || ! hash_equals($expectedSig, (string) $presented)) {
                    $err = BridgeCommon::envelope('webhooks.signature_invalid', 'unauthenticated', 'That signature is not valid.');
                    $fail($err);
                    $signatureResult = ['valid' => false];
                } else {
                    $signatureResult = ['valid' => true];
                }
            } elseif ($op === 'redriveDelivery') {
                if (! BridgeCommon::validActorForm($actor)) {
                    $fail(BridgeCommon::envelope('actor.unresolvable', 'unauthenticated', "The operation's actor cannot be resolved."));
                    $sync();

                    continue;
                }
                $dlId = $step['delivery'] ?? null;
                $dl = ($dlId !== null && isset($deliveries[$dlId])) ? $deliveries[$dlId] : null;
                if ($dl === null) {
                    $fail(BridgeCommon::envelope('webhooks.not_found', 'not-found', 'That delivery does not exist.'));
                    $sync();

                    continue;
                }
                $subjectDl = $dl['id'];
                $ep = $endpoints[$dl['endpoint_id']] ?? null;
                if (! $privileged($actor) && $ep !== null && $actorPrincipal($actor) !== $ep['user_id']) {
                    $fail(BridgeCommon::envelope('webhooks.forbidden', 'forbidden', 'That actor may not redrive this delivery.'));
                    $sync();

                    continue;
                }
                if (! in_array($dl['status'], ['dead', 'failed'], true)) {
                    $fail(BridgeCommon::conflict('webhooks.delivery_not_redrivable', 'Only a dead or failed delivery can be redriven.'));
                    $sync();

                    continue;
                }
                $dl['status'] = 'pending';
                $dl['attempts'] = 0;
                $dl['next_attempt_at'] = null;
                $dl['revision'] = $dl['revision'] + 1;
                $dl['updated_at'] = $now;
                $dl['updated_by'] = $actor;
                $deliveries[$dl['id']] = $dl;
                $writes++;
            } else {
                throw new \RuntimeException('unknown webhooks op: '.var_export($op, true));
            }
            $sync();
        }

        $result = [];
        if ($subjectEp !== null && isset($endpoints[$subjectEp])) {
            $result['endpoint'] = $endpoints[$subjectEp];
        }
        $sortedE = $endpoints;
        ksort($sortedE);
        $result['endpoints'] = array_values($sortedE);
        $result['endpoints_total'] = count($endpoints);
        if ($subjectDl !== null && isset($deliveries[$subjectDl])) {
            $result['delivery'] = $deliveries[$subjectDl];
        }
        $sortedD = $deliveries;
        ksort($sortedD);
        $result['deliveries'] = array_values($sortedD);
        $result['deliveries_total'] = count($deliveries);
        $result['writes'] = $writes;
        if ($registerResult !== null) {
            $result['register_result'] = $registerResult;
        }
        if ($dispatchResult !== null) {
            $result['dispatch_result'] = $dispatchResult;
        }
        if ($signatureResult !== null) {
            $result['signature_result'] = $signatureResult;
        }
        if ($firstError !== null) {
            $result['error'] = $firstError;
        }

        return $result;
    }
}
