<?php

/**
 * RolesBridge — the Roles slice of the LaraSlice conformance
 * bridge: a faithful PHP port of run_roles in the standard's
 * reference runtime (reference_runtime.py). Steps are pure
 * permission queries over the declared assignments and role
 * permissions; the world never mutates, but it is still
 * written through to the SQL store and reloaded before the
 * observations are assembled, per the bridge's discipline.
 */

declare(strict_types=1);

namespace LaraSlice\Bridge;

use stdClass;

final class RolesBridge
{
    /** @var array<string, mixed> */
    private array $world;

    private $persist;

    public function run(array $vector, stdClass $vectorObj, callable $persist): array
    {
        $this->persist = $persist;
        $given = $vector['given'] ?? [];
        $clock = new BridgeClock(is_array($given) ? $given : []);
        $this->world = [
            'assignments' => array_values($given['assignments'] ?? []),
            'role_permissions' => array_values($given['role_permissions'] ?? []),
        ];
        $this->world = ($this->persist)($this->world);

        $assignments = $this->world['assignments'];
        $rolePerms = $this->world['role_permissions'];
        $result = [];
        $stepResults = [];   // list of [step, res]

        foreach (($given['steps'] ?? []) as $step) {
            $now = $clock->step($step);
            $pid = $step['principal'] ?? null;
            $scope = $step['scope'] ?? null;
            $perm = $step['permission'] ?? null;
            $inForce = [];
            $expiredHere = false;
            foreach ($assignments as $a) {
                $same = ($a['principal_id'] ?? null) === $pid && ($a['scope'] ?? null) === $scope;
                if (! $same) {
                    continue;
                }
                if (($a['deleted_at'] ?? null) === null
                    && ($a['expires_at'] ?? null) !== null
                    && BridgeCommon::num($a['expires_at']) <= BridgeCommon::num($now)) {
                    $expiredHere = true;
                }
                if (($a['deleted_at'] ?? null) === null
                    && ($a['revoked_at'] ?? null) === null
                    && (($a['expires_at'] ?? null) === null
                        || BridgeCommon::num($a['expires_at']) > BridgeCommon::num($now))) {
                    $inForce[] = $a;
                }
            }
            $rolesInForce = array_map(fn ($a) => $a['role'] ?? null, $inForce);
            $deny = null;
            $grant = null;
            foreach ($rolePerms as $rp) {
                if (! in_array($rp['role'] ?? null, $rolesInForce, true)) {
                    continue;
                }
                if (($rp['permission'] ?? null) !== $perm) {
                    continue;
                }
                if (($rp['deleted_at'] ?? null) !== null) {
                    continue;
                }
                if (($rp['effect'] ?? null) === 'deny' && $deny === null) {
                    $deny = $rp;
                }
                if (($rp['effect'] ?? null) === 'grant' && $grant === null) {
                    $grant = $rp;
                }
            }
            if ($deny !== null) {
                $res = ['decision' => 'deny', 'matched_effect' => 'deny', 'matched_role' => $deny['role']];
            } elseif ($grant !== null) {
                $res = ['decision' => 'allow', 'matched_effect' => 'grant', 'matched_role' => $grant['role']];
            } else {
                $res = ['decision' => 'deny', 'matched_effect' => null];
                if ($inForce === [] && $expiredHere) {
                    $res['reason'] = 'assignment expired';
                }
            }
            $stepResults[] = [$step, $res];
            $this->world = ($this->persist)($this->world);
        }

        if (count($stepResults) === 1) {
            foreach ($stepResults[0][1] as $k => $v) {
                $result[$k] = $v;
            }
        }
        $result['results'] = array_map(fn ($sr) => $sr[1], $stepResults);
        $assignmentScopes = [];
        foreach ($assignments as $a) {
            $assignmentScopes[] = $a['scope'] ?? null;
        }
        foreach ($stepResults as [$step, $res]) {
            if (($res['decision'] ?? null) === 'allow' && ! array_key_exists('granted_in_scope', $result)) {
                $result['granted_in_scope'] = $res;
            }
            if (in_array($step['scope'] ?? null, $assignmentScopes, true)) {
                if (! array_key_exists('in_scope_a', $result)) {
                    $result['in_scope_a'] = $res;
                }
                $permKnown = false;
                foreach ($rolePerms as $rp) {
                    if (($rp['permission'] ?? null) === ($step['permission'] ?? null)) {
                        $permKnown = true;
                        break;
                    }
                }
                if (! $permKnown && ! array_key_exists('not_granted', $result)) {
                    $result['not_granted'] = $res;
                }
            } else {
                if (! array_key_exists('in_scope_b', $result)) {
                    $result['in_scope_b'] = $res;
                }
                if (! array_key_exists('other_scope', $result)) {
                    $result['other_scope'] = $res;
                }
            }
        }

        return $result;
    }
}
