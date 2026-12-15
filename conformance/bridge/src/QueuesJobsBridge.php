<?php

/**
 * QueuesJobsBridge — the Queues/Jobs slice of the LaraSlice
 * conformance bridge: a faithful PHP port of run_queuesjobs in
 * the standard's reference runtime (reference_runtime.py). The
 * whole world (pending jobs, failed jobs, actors) is written
 * through to the SQL store and reloaded after seeding and after
 * every step, so observations are computed over persisted state.
 */

declare(strict_types=1);

namespace LaraSlice\Bridge;

use stdClass;

final class QueuesJobsBridge
{
    private const REGISTRY = [
        ['name' => 'notifications.digest.flush', 'job' => 'FlushNotificationDigest',
            'queue' => 'notifications', 'attempts' => 3, 'timeout' => 120, 'backoff' => [10, 60]],
        ['name' => 'webhooks.delivery.deliver', 'job' => 'DeliverWebhookDelivery',
            'queue' => 'webhooks', 'attempts' => 5, 'timeout' => 60, 'backoff' => [60, 300, 1500]],
        ['name' => 'reports.generate', 'job' => 'GenerateReport',
            'queue' => 'reports', 'attempts' => 2, 'timeout' => 300, 'backoff' => [30]],
    ];

    private const DEFAULT_POLICY = ['queue' => 'default', 'attempts' => 3,
        'timeout' => 60, 'backoff' => [10, 60, 300]];

    private const EXCERPT = 120;

    /** @var array<string, mixed> */
    private array $world;

    private $persist;

    public function run(array $vector, stdClass $vectorObj, callable $persist): array
    {
        $this->persist = $persist;
        $given = $vector['given'] ?? [];
        $clock = new BridgeClock(is_array($given) ? $given : []);

        $registry = $given['registry'] ?? self::REGISTRY;
        $actors = $given['actors'] ?? [];
        $pending = [];
        foreach (($given['pending'] ?? []) as $row) {
            $r = ['name' => null, 'attempts_made' => 0, 'registered' => true, 'enqueued_at' => null];
            $pending[$row['id']] = array_merge($r, $row);
        }
        $failed = [];
        foreach (($given['failed'] ?? []) as $row) {
            $r = ['queue' => 'default', 'payload' => '', 'exception' => '', 'failed_at' => null];
            $failed[$row['id']] = array_merge($r, $row);
        }

        $mkWorld = function () use (&$pending, &$failed, &$actors): array {
            return ['pending' => $pending, 'failed' => $failed, 'actors' => $actors];
        };
        $this->world = ($this->persist)($mkWorld());
        $sync = function () use (&$pending, &$failed, &$actors, $mkWorld): void {
            $this->world = ($this->persist)($mkWorld());
            $pending = $this->world['pending'];
            $failed = $this->world['failed'];
            $actors = $this->world['actors'];
        };
        $sync();

        $writes = 0;
        $firstError = null;
        $policyResult = null;
        $dispatchResult = null;
        $retryResult = null;
        $forgetResult = null;
        $healthResult = null;

        $fail = function (array $err) use (&$firstError): void {
            if ($firstError === null) {
                $firstError = $err;
            }
        };
        $findEntry = function ($key) use (&$registry) {
            foreach ($registry as $e) {
                if ($key !== null && ($key === ($e['name'] ?? null) || $key === ($e['job'] ?? null))) {
                    return $e;
                }
            }

            return null;
        };
        $validEntry = static function (array $e): bool {
            if (! is_string($e['queue'] ?? null) || $e['queue'] === '') {
                return false;
            }
            if (! is_int($e['attempts'] ?? null) || $e['attempts'] < 1) {
                return false;
            }
            if (! is_int($e['timeout'] ?? null) || $e['timeout'] < 1) {
                return false;
            }
            if (! is_array($e['backoff'] ?? null)) {
                return false;
            }
            foreach ($e['backoff'] as $b) {
                if (! is_int($b) || $b < 0) {
                    return false;
                }
            }

            return true;
        };
        $resolve = function ($key) use ($findEntry, $validEntry): array {
            $e = $findEntry($key);
            if ($e === null) {
                $p = self::DEFAULT_POLICY;
                $p['job'] = $key;
                $p['name'] = null;
                $p['registered'] = false;

                // Keep the oracle's key order: job, name, registered
                // precede nothing in the subset comparison; order is
                // irrelevant to the runner, values are normative.
                return [['job' => $key, 'name' => null, 'registered' => false,
                    'queue' => $p['queue'], 'attempts' => $p['attempts'],
                    'timeout' => $p['timeout'], 'backoff' => $p['backoff']], null];
            }
            if (! $validEntry($e)) {
                return [null, BridgeCommon::envelope('queuesjobs.invalid_policy', 'validation',
                    "That job's registry policy is not valid.")];
            }

            return [['job' => $e['job'], 'name' => $e['name'], 'registered' => true,
                'queue' => $e['queue'], 'attempts' => $e['attempts'],
                'timeout' => $e['timeout'], 'backoff' => array_values($e['backoff'])], null];
        };
        $canEdit = function ($actor) use (&$actors): bool {
            if (is_string($actor) && str_starts_with($actor, 'system:')) {
                return true;
            }
            $perms = $actors[$actor]['permissions'] ?? [];

            return in_array('queues.edit', $perms, true) || in_array('queues.*', $perms, true);
        };
        $nextId = static function (array $rows): int {
            $max = 0;
            foreach ($rows as $r) {
                $max = max($max, (int) $r['id']);
            }

            return $max + 1;
        };
        $presentFailed = function (array $row) use ($findEntry): array {
            $e = $findEntry($row['job']);

            return ['id' => $row['id'], 'job' => $row['job'],
                'name' => $e['name'] ?? null, 'registered' => $e !== null,
                'queue' => $row['queue'],
                'payload_excerpt' => mb_substr((string) ($row['payload'] ?? ''), 0, self::EXCERPT),
                'exception_excerpt' => mb_substr((string) ($row['exception'] ?? ''), 0, self::EXCERPT),
                'failed_at' => $row['failed_at'] ?? null];
        };

        foreach (($given['steps'] ?? []) as $step) {
            $now = $clock->step($step);
            $op = $step['op'] ?? null;
            $actor = $step['actor'] ?? null;
            $gate = function () use ($actor, $fail): bool {
                if (! BridgeCommon::validActorForm($actor)) {
                    $fail(BridgeCommon::envelope('actor.unresolvable', 'unauthenticated',
                        "The operation's actor cannot be resolved."));

                    return false;
                }

                return true;
            };
            if ($op === 'resolvePolicy') {
                if (! $gate()) {
                    continue;
                }
                $inp = $step['input'] ?? [];
                $key = $inp['job'] ?? $inp['name'] ?? null;
                [$policy, $err] = $resolve($key);
                if ($err !== null) {
                    $fail($err);

                    continue;
                }
                $policyResult = $policy;
            } elseif ($op === 'dispatch') {
                if (! $gate()) {
                    continue;
                }
                $inp = $step['input'] ?? [];
                $key = $inp['job'] ?? $inp['name'] ?? null;
                [$policy, $err] = $resolve($key);
                if ($err !== null) {
                    $fail($err);
                    $dispatchResult = ['error' => $err];

                    continue;
                }
                $pid = $nextId(array_values($pending));
                $pending[$pid] = ['id' => $pid, 'job' => $policy['job'], 'name' => $policy['name'],
                    'queue' => $policy['queue'], 'attempts' => $policy['attempts'],
                    'timeout' => $policy['timeout'], 'backoff' => $policy['backoff'],
                    'attempts_made' => 0, 'registered' => $policy['registered'],
                    'enqueued_at' => $now];
                $writes++;
                $dispatchResult = ['queued' => 1, 'job' => $policy['job'],
                    'registered' => $policy['registered'], 'queue' => $policy['queue'],
                    'attempts' => $policy['attempts'], 'timeout' => $policy['timeout'],
                    'backoff' => $policy['backoff']];
                $sync();
            } elseif ($op === 'listFailed') {
                if (! $gate()) {
                    continue;
                }
            } elseif ($op === 'retryFailed' || $op === 'forgetFailed') {
                if (! $gate()) {
                    continue;
                }
                $inp = $step['input'] ?? [];
                $fid = $inp['failed'] ?? null;
                if (! $canEdit($actor)) {
                    $fail(BridgeCommon::envelope('queuesjobs.forbidden', 'forbidden',
                        'That actor may not perform this operation.'));

                    continue;
                }
                if (! isset($failed[$fid])) {
                    $fail(BridgeCommon::envelope('queuesjobs.not_found', 'not-found',
                        'That failed job does not exist.'));

                    continue;
                }
                $row = $failed[$fid];
                unset($failed[$fid]);
                $writes++;
                if ($op === 'retryFailed') {
                    [$policy, $err] = $resolve($row['job']);
                    if ($err !== null) {
                        $policy = ['job' => $row['job'], 'name' => null,
                            'registered' => $findEntry($row['job']) !== null,
                            'queue' => self::DEFAULT_POLICY['queue'],
                            'attempts' => self::DEFAULT_POLICY['attempts'],
                            'timeout' => self::DEFAULT_POLICY['timeout'],
                            'backoff' => self::DEFAULT_POLICY['backoff']];
                    }
                    $pid = $nextId(array_values($pending));
                    $pending[$pid] = ['id' => $pid, 'job' => $row['job'], 'name' => $policy['name'],
                        'queue' => $row['queue'], 'attempts' => $policy['attempts'],
                        'timeout' => $policy['timeout'], 'backoff' => $policy['backoff'],
                        'attempts_made' => 0, 'registered' => $policy['registered'],
                        'enqueued_at' => $now];
                    $writes++;
                    $retryResult = ['retried' => 1, 'job' => $row['job']];
                } else {
                    $forgetResult = ['forgotten' => 1];
                }
                $sync();
            } elseif ($op === 'health') {
                if (! $gate()) {
                    continue;
                }
                $queues = [];
                $ids = array_keys($pending);
                sort($ids);
                foreach ($ids as $id) {
                    $q = $pending[$id]['queue'];
                    $queues[$q] = ($queues[$q] ?? 0) + 1;
                }
                ksort($queues);
                $oldest = null;
                if ($pending !== []) {
                    $min = null;
                    foreach ($pending as $r) {
                        $min = $min === null ? $r['enqueued_at'] : min($min, $r['enqueued_at']);
                    }
                    $oldest = intdiv($now - $min, 1000);
                }
                $healthResult = ['queues' => $queues, 'pending_total' => count($pending),
                    'failed_total' => count($failed), 'oldest_pending_age_seconds' => $oldest];
            } else {
                throw new \RuntimeException("unknown queuesjobs op: {$op}");
            }
        }

        $result = [];
        if ($policyResult !== null) {
            $result['policy'] = $policyResult;
        }
        if ($dispatchResult !== null) {
            $result['dispatch_result'] = $dispatchResult;
        }
        if ($retryResult !== null) {
            $result['retry_result'] = $retryResult;
        }
        if ($forgetResult !== null) {
            $result['forget_result'] = $forgetResult;
        }
        if ($healthResult !== null) {
            $result['health_result'] = $healthResult;
        }
        $pIds = array_keys($pending);
        sort($pIds);
        $result['pending'] = [];
        foreach ($pIds as $id) {
            $result['pending'][] = $pending[$id];
        }
        $result['pending_total'] = count($pending);
        $fIds = array_keys($failed);
        sort($fIds);
        $result['failed'] = [];
        foreach ($fIds as $id) {
            $result['failed'][] = $presentFailed($failed[$id]);
        }
        $result['failed_total'] = count($failed);
        $result['writes'] = $writes;
        if ($firstError !== null) {
            $result['error'] = $firstError;
        }

        return $result;
    }
}
