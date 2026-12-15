<?php

/**
 * NotificationsBridge — the Notifications slice of the
 * LaraSlice conformance bridge: a faithful PHP port of
 * run_notifications in the standard's reference runtime
 * (reference_runtime.py). The whole world (notifications,
 * preferences, digest batches, principals) is written through
 * to the SQL store and reloaded after seeding and after every
 * step, so observations are computed over persisted state.
 */

declare(strict_types=1);

namespace LaraSlice\Bridge;

use stdClass;

final class NotificationsBridge
{
    private const TYPES = [
        'welcome' => ['channels' => ['inapp', 'mail'], 'template' => 'welcome'],
        'security.alert' => ['channels' => ['inapp', 'mail'], 'template' => 'security_alert'],
        'announcement' => ['channels' => ['inapp', 'mail'], 'template' => 'announcement'],
        'inapp.only' => ['channels' => ['inapp'], 'template' => 'inapp_only'],
    ];

    private const TEMPLATES = [
        'welcome' => ['subject' => 'Welcome, {name}!', 'body' => 'Hello {name}, welcome aboard.'],
        'security_alert' => ['subject' => 'Security alert', 'body' => 'Alert: {detail}'],
        'announcement' => ['subject' => 'Announcement: {title}', 'body' => '{title}: {body}'],
        'inapp_only' => ['subject' => '{title}', 'body' => '{body}'],
    ];

    private const CHANNELS = ['inapp', 'mail'];

    /** @var array<string, mixed> */
    private array $world;

    private $persist;

    private static function render(string $text, array $data): string
    {
        $out = $text;
        foreach ($data as $k => $v) {
            if (is_scalar($v) || $v === null) {
                $out = str_replace('{'.$k.'}', (string) $v, $out);
            }
        }

        return $out;
    }

    /** Python json.dumps(data, sort_keys=True, separators=(",", ":")) */
    private static function canonData($v): string
    {
        if (is_array($v)) {
            if (array_is_list($v)) {
                return '['.implode(',', array_map(fn ($x) => self::canonData($x), $v)).']';
            }
            $keys = array_keys($v);
            sort($keys, SORT_STRING);
            $parts = [];
            foreach ($keys as $k) {
                $parts[] = json_encode((string) $k, JSON_UNESCAPED_SLASHES).':'.self::canonData($v[$k]);
            }

            return '{'.implode(',', $parts).'}';
        }
        if (is_string($v)) {
            return json_encode($v, JSON_UNESCAPED_SLASHES);
        }
        if (is_bool($v)) {
            return $v ? 'true' : 'false';
        }
        if ($v === null) {
            return 'null';
        }

        return (string) $v;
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
        $templates = $given['templates'] ?? self::TEMPLATES;
        if ($templates instanceof JObj) {
            $templates = $templates->map;
        }

        $notifications = [];
        foreach (($given['notifications'] ?? []) as $row) {
            $r = ['data' => null, 'read_at' => null, 'digest_batch_id' => null, 'revision' => 1,
                'created_at' => null, 'created_by' => null, 'updated_at' => null, 'updated_by' => null];
            $notifications[$row['id']] = array_merge($r, $row);
        }
        $preferences = [];
        foreach (($given['preferences'] ?? []) as $row) {
            $r = ['enabled' => true, 'delivery' => null, 'revision' => 1,
                'created_at' => null, 'created_by' => null, 'updated_at' => null, 'updated_by' => null];
            $preferences[$row['id']] = array_merge($r, $row);
        }
        $batches = [];
        foreach (($given['batches'] ?? []) as $row) {
            $r = ['revision' => 1, 'created_at' => null, 'created_by' => null,
                'updated_at' => null, 'updated_by' => null];
            $batches[$row['id']] = array_merge($r, $row);
        }

        $mkWorld = function () use (&$notifications, &$preferences, &$batches, &$principals): array {
            return ['notifications' => $notifications, 'preferences' => $preferences,
                'batches' => $batches, 'principals' => $principals];
        };
        $this->world = ($this->persist)($mkWorld());
        $sync = function () use (&$notifications, &$preferences, &$batches, &$principals, $mkWorld): void {
            $this->world = ($this->persist)($mkWorld());
            $notifications = $this->world['notifications'];
            $preferences = $this->world['preferences'];
            $batches = $this->world['batches'];
            $principals = $this->world['principals'];
        };

        $writes = 0;
        $firstError = null;
        $subjectNt = null;
        $subjectPref = null;
        $subjectBatch = null;
        $subjectPrincipal = null;
        $dispatchResult = null;
        $digestResult = null;
        $markAllResult = null;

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
        $findPref = function ($pid, $type, $channel) use (&$preferences) {
            foreach ($preferences as $p) {
                if ($p['user_id'] === $pid && $p['type'] === $type && $p['channel'] === $channel) {
                    return $p;
                }
            }

            return null;
        };

        foreach (($given['steps'] ?? []) as $step) {
            $now = $clock->step($step);
            $op = $step['op'] ?? null;
            $actor = $step['actor'] ?? null;

            if ($op === 'notify') {
                if (! BridgeCommon::validActorForm($actor)) {
                    $fail(BridgeCommon::envelope('actor.unresolvable', 'unauthenticated', "The operation's actor cannot be resolved."));
                    $sync();

                    continue;
                }
                $inp = $step['input'] ?? [];
                if (! is_array($inp)) {
                    $err = BridgeCommon::validation('notifications.invalid_input', 'That input is not valid for this operation.');
                    $fail($err);
                    $dispatchResult = ['error' => $err];
                    $sync();

                    continue;
                }
                $targetId = $inp['principal'] ?? null;
                $subjectPrincipal = $targetId;
                $target = ($targetId !== null && isset($principals[$targetId])) ? $principals[$targetId] : null;
                if ($target === null) {
                    $err = BridgeCommon::envelope('notifications.principal_not_found', 'not-found', 'That principal does not exist.');
                    $fail($err);
                    $dispatchResult = ['error' => $err];
                    $sync();

                    continue;
                }
                if (($target['status'] ?? null) !== 'active') {
                    $err = BridgeCommon::conflict('notifications.principal_not_active', 'Notifications can be sent only to an active principal.');
                    $fail($err);
                    $dispatchResult = ['error' => $err];
                    $sync();

                    continue;
                }
                if (! $privileged($actor) && $actorPrincipal($actor) !== $targetId) {
                    $err = BridgeCommon::envelope('notifications.forbidden', 'forbidden', 'That actor may not notify another principal.');
                    $fail($err);
                    $dispatchResult = ['error' => $err];
                    $sync();

                    continue;
                }
                $type = $inp['type'] ?? null;
                if (! is_string($type) || ! isset(self::TYPES[$type])) {
                    $err = BridgeCommon::validation('notifications.unknown_type', 'That notification type is not in the registry.');
                    $fail($err);
                    $dispatchResult = ['error' => $err];
                    $sync();

                    continue;
                }
                $specRow = self::TYPES[$type];
                $template = $templates[$specRow['template']] ?? null;
                if ($template === null) {
                    $err = BridgeCommon::validation('notifications.template_missing', 'That notification type has no template.');
                    $fail($err);
                    $dispatchResult = ['error' => $err];
                    $sync();

                    continue;
                }
                if ($template instanceof JObj) {
                    $template = $template->map;
                }
                $data = $inp['data'] ?? [];
                if ($data instanceof JObj) {
                    $data = $data->map;
                }
                if (! is_array($data)) {
                    $data = [];
                }
                $subject = self::render((string) $template['subject'], $data);
                $body = self::render((string) $template['body'], $data);
                $dataJson = self::canonData($data);
                $created = 0;
                $ids = [];
                foreach (self::CHANNELS as $channel) {
                    if (! in_array($channel, $specRow['channels'], true)) {
                        continue;
                    }
                    $pref = $findPref($targetId, $type, $channel);
                    $enabled = $pref === null ? true : BridgeCommon::pyBool($pref['enabled'] ?? true);
                    $delivery = $pref === null ? 'immediate' : ($pref['delivery'] ?? 'immediate');
                    if (! $enabled) {
                        continue;
                    }
                    $nid = BridgeCommon::nextId(array_values($notifications));
                    $status = 'delivered';
                    if ($channel === 'mail') {
                        $status = $delivery === 'digest' ? 'digest_pending' : 'sent';
                    }
                    $notifications[$nid] = ['id' => $nid, 'user_id' => $targetId, 'type' => $type,
                        'channel' => $channel, 'subject' => $subject, 'body' => $body,
                        'data' => $dataJson, 'status' => $status, 'read_at' => null,
                        'digest_batch_id' => null, 'revision' => 1, 'created_at' => $now,
                        'created_by' => $actor, 'updated_at' => $now, 'updated_by' => $actor];
                    $writes++;
                    $created++;
                    $ids[] = $nid;
                    $subjectNt = $nid;
                }
                $dispatchResult = ['created' => $created, 'notification_ids' => $ids];
            } elseif ($op === 'setPreference') {
                if (! BridgeCommon::validActorForm($actor)) {
                    $fail(BridgeCommon::envelope('actor.unresolvable', 'unauthenticated', "The operation's actor cannot be resolved."));
                    $sync();

                    continue;
                }
                $inp = $step['input'] ?? [];
                $targetId = is_array($inp) ? ($inp['principal'] ?? null) : null;
                $subjectPrincipal = $targetId;
                $target = ($targetId !== null && isset($principals[$targetId])) ? $principals[$targetId] : null;
                if ($target === null) {
                    $fail(BridgeCommon::envelope('notifications.principal_not_found', 'not-found', 'That principal does not exist.'));
                    $sync();

                    continue;
                }
                if (! $privileged($actor) && $actorPrincipal($actor) !== $targetId) {
                    $fail(BridgeCommon::envelope('notifications.forbidden', 'forbidden', "That actor may not change another principal's preferences."));
                    $sync();

                    continue;
                }
                $type = $inp['type'] ?? null;
                $channel = $inp['channel'] ?? null;
                if (! is_string($type) || ! isset(self::TYPES[$type])) {
                    $fail(BridgeCommon::validation('notifications.unknown_type', 'That notification type is not in the registry.'));
                    $sync();

                    continue;
                }
                if (! in_array($channel, self::CHANNELS, true)) {
                    $fail(BridgeCommon::validation('notifications.invalid_input', 'That input is not valid for this operation.'));
                    $sync();

                    continue;
                }
                $delivery = $inp['delivery'] ?? null;
                if ($delivery !== null && ! in_array($delivery, ['immediate', 'digest'], true)) {
                    $fail(BridgeCommon::validation('notifications.invalid_input', 'That input is not valid for this operation.'));
                    $sync();

                    continue;
                }
                $pref = $findPref($targetId, $type, $channel);
                if ($pref === null) {
                    $pid = BridgeCommon::nextId(array_values($preferences));
                    $pref = ['id' => $pid, 'user_id' => $targetId, 'type' => $type, 'channel' => $channel,
                        'enabled' => true, 'delivery' => null, 'revision' => 1,
                        'created_at' => $now, 'created_by' => $actor, 'updated_at' => $now, 'updated_by' => $actor];
                    $preferences[$pid] = $pref;
                } else {
                    $pref['revision'] = $pref['revision'] + 1;
                    $pref['updated_at'] = $now;
                    $pref['updated_by'] = $actor;
                }
                if (array_key_exists('enabled', $inp)) {
                    $pref['enabled'] = BridgeCommon::pyBool($inp['enabled']);
                }
                if ($delivery !== null) {
                    $pref['delivery'] = $delivery;
                }
                $preferences[$pref['id']] = $pref;
                $writes++;
                $subjectPref = $pref['id'];
            } elseif ($op === 'markRead') {
                if (! BridgeCommon::validActorForm($actor)) {
                    $fail(BridgeCommon::envelope('actor.unresolvable', 'unauthenticated', "The operation's actor cannot be resolved."));
                    $sync();

                    continue;
                }
                $ntId = $step['notification'] ?? null;
                $row = ($ntId !== null && isset($notifications[$ntId])) ? $notifications[$ntId] : null;
                if ($row === null) {
                    $fail(BridgeCommon::envelope('notifications.not_found', 'not-found', 'That notification does not exist.'));
                    $sync();

                    continue;
                }
                $subjectNt = $row['id'];
                $subjectPrincipal = $row['user_id'];
                if (! $privileged($actor) && $actorPrincipal($actor) !== $row['user_id']) {
                    $fail(BridgeCommon::envelope('notifications.forbidden', 'forbidden', "That actor may not read another principal's notifications."));
                    $sync();

                    continue;
                }
                if (($row['read_at'] ?? null) === null) {
                    $row['read_at'] = $now;
                    $row['revision'] = $row['revision'] + 1;
                    $row['updated_at'] = $now;
                    $row['updated_by'] = $actor;
                    $notifications[$row['id']] = $row;
                    $writes++;
                }
            } elseif ($op === 'markAllRead') {
                if (! BridgeCommon::validActorForm($actor)) {
                    $fail(BridgeCommon::envelope('actor.unresolvable', 'unauthenticated', "The operation's actor cannot be resolved."));
                    $sync();

                    continue;
                }
                $pid = $actorPrincipal($actor);
                if ($pid === null && $privileged($actor)) {
                    $pid = ($step['input'] ?? [])['principal'] ?? null;
                }
                $subjectPrincipal = $pid;
                $marked = 0;
                $sorted = $notifications;
                ksort($sorted);
                foreach ($sorted as $row) {
                    if ($row['user_id'] === $pid && $row['channel'] === 'inapp' && ($row['read_at'] ?? null) === null) {
                        $row['read_at'] = $now;
                        $row['revision'] = $row['revision'] + 1;
                        $row['updated_at'] = $now;
                        $row['updated_by'] = $actor;
                        $notifications[$row['id']] = $row;
                        $marked++;
                        $writes++;
                        $subjectNt = $row['id'];
                    }
                }
                $markAllResult = ['marked' => $marked];
            } elseif ($op === 'flushDigest') {
                if (! BridgeCommon::validActorForm($actor)) {
                    $fail(BridgeCommon::envelope('actor.unresolvable', 'unauthenticated', "The operation's actor cannot be resolved."));
                    $sync();

                    continue;
                }
                $inp = $step['input'] ?? [];
                $pid = is_array($inp) ? ($inp['principal'] ?? null) : null;
                if ($pid === null) {
                    $pid = $actorPrincipal($actor);
                }
                $subjectPrincipal = $pid;
                if (! $privileged($actor) && $actorPrincipal($actor) !== $pid) {
                    $fail(BridgeCommon::envelope('notifications.forbidden', 'forbidden', "That actor may not flush another principal's digest."));
                    $sync();

                    continue;
                }
                $pending = [];
                $sorted = $notifications;
                ksort($sorted);
                foreach ($sorted as $row) {
                    if ($row['user_id'] === $pid && $row['channel'] === 'mail' && $row['status'] === 'digest_pending') {
                        $pending[] = $row;
                    }
                }
                if ($pending === []) {
                    $digestResult = ['sent' => 0, 'batched' => 0];
                    $sync();

                    continue;
                }
                $bid = BridgeCommon::nextId(array_values($batches));
                $bodies = array_map(fn ($r) => $r['body'], $pending);
                $batches[$bid] = ['id' => $bid, 'user_id' => $pid, 'count' => count($pending),
                    'subject' => 'Digest: '.count($pending).' notifications',
                    'body' => implode("\n", $bodies), 'status' => 'sent', 'revision' => 1,
                    'created_at' => $now, 'created_by' => $actor, 'updated_at' => $now, 'updated_by' => $actor];
                $writes++;
                foreach ($pending as $row) {
                    $row['status'] = 'sent';
                    $row['digest_batch_id'] = $bid;
                    $row['revision'] = $row['revision'] + 1;
                    $row['updated_at'] = $now;
                    $row['updated_by'] = $actor;
                    $notifications[$row['id']] = $row;
                    $writes++;
                }
                $subjectBatch = $bid;
                $digestResult = ['sent' => 1, 'batched' => count($pending)];
            } else {
                throw new \RuntimeException('unknown notifications op: '.var_export($op, true));
            }
            $sync();
        }

        $result = [];
        if ($subjectNt !== null && isset($notifications[$subjectNt])) {
            $result['notification'] = $notifications[$subjectNt];
        }
        $sortedN = $notifications;
        ksort($sortedN);
        $result['notifications'] = array_values($sortedN);
        $result['notifications_total'] = count($notifications);
        if ($subjectPref !== null && isset($preferences[$subjectPref])) {
            $result['preference'] = $preferences[$subjectPref];
        }
        $sortedP = $preferences;
        ksort($sortedP);
        $result['preferences'] = array_values($sortedP);
        $result['preferences_total'] = count($preferences);
        if ($subjectBatch !== null && isset($batches[$subjectBatch])) {
            $result['batch'] = $batches[$subjectBatch];
        }
        $sortedB = $batches;
        ksort($sortedB);
        $result['batches'] = array_values($sortedB);
        $result['batches_total'] = count($batches);
        if ($subjectPrincipal !== null) {
            $unread = 0;
            foreach ($notifications as $r) {
                if ($r['user_id'] === $subjectPrincipal && $r['channel'] === 'inapp' && ($r['read_at'] ?? null) === null) {
                    $unread++;
                }
            }
            $result['unread_count'] = $unread;
        }
        $result['writes'] = $writes;
        if ($dispatchResult !== null) {
            $result['dispatch_result'] = $dispatchResult;
        }
        if ($digestResult !== null) {
            $result['digest_result'] = $digestResult;
        }
        if ($markAllResult !== null) {
            $result['mark_all_result'] = $markAllResult;
        }
        if ($firstError !== null) {
            $result['error'] = $firstError;
        }

        return $result;
    }
}
