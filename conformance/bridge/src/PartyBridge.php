<?php

/**
 * PartyBridge — the Party slice of the LaraSlice conformance
 * bridge: a faithful PHP port of run_party in the standard's
 * reference runtime (reference_runtime.py). Parties, the 1:1
 * principal link and membership edges are written through to
 * the SQL store and reloaded after seeding and after every
 * step, so observations are computed over persisted state.
 */

declare(strict_types=1);

namespace LaraSlice\Bridge;

use stdClass;

final class PartyBridge
{
    /** @var array<string, mixed> */
    private array $world;

    private $persist;

    private const TRANSITIONS = [
        'active|suspended', 'suspended|active',
        'active|deactivated', 'suspended|deactivated',
        'deactivated|active', 'deactivated|anonymised',
        'anonymised|purged',
    ];

    private const CORE_RELATIONSHIPS = ['member-of', 'employee-of', 'child-of', 'guardian-of'];

    private static function partyDefaults(): array
    {
        return ['type' => 'person', 'subtype' => null, 'name' => '', 'status' => 'active',
            'is_tenant' => false, 'revision' => 1, 'created_at' => null,
            'created_by' => null, 'updated_at' => null, 'updated_by' => null,
            'status_actor' => null, 'status_changed_at' => null,
            'anonymised_at' => null, 'purged_at' => null];
    }

    private static function linkDefaults(): array
    {
        return ['revision' => 1, 'created_at' => null, 'created_by' => null,
            'updated_at' => null, 'updated_by' => null];
    }

    private static function membershipDefaults(): array
    {
        return ['role_in_context' => null, 'valid_from' => null, 'valid_to' => null,
            'status' => 'active', 'revision' => 1, 'granted_by' => null,
            'granted_at' => null, 'revoked_by' => null, 'revoked_at' => null,
            'created_at' => null, 'created_by' => null, 'updated_at' => null,
            'updated_by' => null];
    }

    private static function relationshipOk($rel): bool
    {
        if (in_array($rel, self::CORE_RELATIONSHIPS, true)) {
            return true;
        }

        return is_string($rel) && preg_match('/^[a-z][a-z0-9_-]*[:.][a-z][a-z0-9_-]*$/', $rel) === 1;
    }

    public function run(array $vector, stdClass $vectorObj, callable $persist): array
    {
        $this->persist = $persist;
        $given = $vector['given'] ?? [];
        $clock = new BridgeClock(is_array($given) ? $given : []);

        $parties = [];
        $links = [];
        $memberships = [];
        $subject = null;
        $lastMembership = null;

        foreach (($given['parties'] ?? []) as $row) {
            $r = array_merge(self::partyDefaults(), $row);
            $parties[$r['id']] = $r;
            if ($subject === null) {
                $subject = $r['id'];
            }
        }
        foreach (($given['links'] ?? []) as $row) {
            $r = array_merge(self::linkDefaults(), $row);
            $links[$r['party_id']] = $r;
        }
        foreach (($given['memberships'] ?? []) as $row) {
            $r = array_merge(self::membershipDefaults(), $row);
            $memberships[$r['id']] = $r;
            if ($lastMembership === null) {
                $lastMembership = $r['id'];
            }
        }

        $this->world = ($this->persist)(['parties' => $parties, 'links' => $links, 'memberships' => $memberships]);
        $parties = $this->world['parties'];
        $links = $this->world['links'];
        $memberships = $this->world['memberships'];

        $writes = 0;
        $denials = 0;
        $firstError = null;
        $lastDelegation = null;

        $fail = function (array $err) use (&$firstError): void {
            if ($firstError === null) {
                $firstError = $err;
            }
        };
        $sync = function () use (&$parties, &$links, &$memberships): void {
            $this->world = ($this->persist)(['parties' => $parties, 'links' => $links, 'memberships' => $memberships]);
            $parties = $this->world['parties'];
            $links = $this->world['links'];
            $memberships = $this->world['memberships'];
        };

        foreach (($given['steps'] ?? []) as $step) {
            $now = $clock->step($step);
            $op = $step['op'] ?? null;
            $actor = $step['actor'] ?? null;
            $gated = BridgeCommon::validActorForm($actor);
            if (! $gated) {
                $fail(BridgeCommon::envelope('actor.unresolvable', 'unauthenticated', "The operation's actor cannot be resolved."));
                $sync();

                continue;
            }

            if ($op === 'createParty') {
                $inp = $step['input'] ?? [];
                $ptype = $inp['type'] ?? null;
                if (! in_array($ptype, ['person', 'organization'], true)) {
                    $fail(BridgeCommon::validation('party.invalid_type', "A party's type must be person or organization."));
                    $sync();

                    continue;
                }
                $linkPrincipal = $inp['linkPrincipal'] ?? null;
                if ($linkPrincipal !== null) {
                    if ($ptype !== 'person') {
                        $fail(BridgeCommon::validation('party.link_requires_person', 'Only a Person party can link to a principal.'));
                        $sync();

                        continue;
                    }
                    $conflict = false;
                    foreach ($links as $l) {
                        if (($l['principal_id'] ?? null) === $linkPrincipal) {
                            $conflict = true;
                            break;
                        }
                    }
                    if ($conflict) {
                        $fail(BridgeCommon::conflict('party.link_conflict', 'That principal is already linked to a party.'));
                        $sync();

                        continue;
                    }
                }
                $pid = BridgeCommon::nextId(array_values($parties));
                $row = self::partyDefaults();
                $row = array_merge($row, [
                    'id' => $pid, 'type' => $ptype, 'subtype' => $inp['subtype'] ?? null,
                    'name' => $inp['name'] ?? '', 'status' => 'active',
                    'is_tenant' => ! empty($inp['isTenant']), 'revision' => 1,
                    'created_at' => $now, 'created_by' => $actor,
                    'updated_at' => $now, 'updated_by' => $actor,
                    'status_actor' => $actor, 'status_changed_at' => $now,
                ]);
                $parties[$pid] = $row;
                if ($linkPrincipal !== null) {
                    $lr = self::linkDefaults();
                    $lr = array_merge($lr, [
                        'party_id' => $pid, 'principal_id' => $linkPrincipal,
                        'revision' => 1, 'created_at' => $now, 'created_by' => $actor,
                        'updated_at' => $now, 'updated_by' => $actor,
                    ]);
                    $links[$pid] = $lr;
                }
                $writes++;
                $subject = $pid;
            } elseif ($op === 'linkPrincipal') {
                $row = $parties[$step['party'] ?? null] ?? null;
                if ($row === null) {
                    $fail(BridgeCommon::envelope('party.not_found', 'not-found', 'That party does not exist.'));
                    $sync();

                    continue;
                }
                if ($row['type'] !== 'person') {
                    $fail(BridgeCommon::validation('party.link_requires_person', 'Only a Person party can link to a principal.'));
                    $sync();

                    continue;
                }
                $principal = $step['principal'] ?? null;
                $conflict = isset($links[$row['id']]);
                if (! $conflict) {
                    foreach ($links as $l) {
                        if (($l['principal_id'] ?? null) === $principal) {
                            $conflict = true;
                            break;
                        }
                    }
                }
                if ($conflict) {
                    $fail(BridgeCommon::conflict('party.link_conflict', 'That party or principal is already linked.'));
                    $sync();

                    continue;
                }
                $lr = self::linkDefaults();
                $lr = array_merge($lr, [
                    'party_id' => $row['id'], 'principal_id' => $principal,
                    'revision' => 1, 'created_at' => $now, 'created_by' => $actor,
                    'updated_at' => $now, 'updated_by' => $actor,
                ]);
                $links[$row['id']] = $lr;
                $writes++;
                $subject = $row['id'];
            } elseif ($op === 'transition') {
                $row = $parties[$step['party'] ?? null] ?? null;
                if ($row === null) {
                    $fail(BridgeCommon::envelope('party.not_found', 'not-found', 'That party does not exist.'));
                    $sync();

                    continue;
                }
                $to = $step['to'] ?? null;
                if (! in_array($row['status'].'|'.$to, self::TRANSITIONS, true)) {
                    $fail(BridgeCommon::conflict('party.illegal_transition', 'That lifecycle transition is not permitted.'));
                    $sync();

                    continue;
                }
                $exp = $step['expectedRevision'] ?? null;
                if ($exp !== null && $exp !== $row['revision']) {
                    $fail(BridgeCommon::conflict('party.revision_conflict', 'The party has changed since it was read.'));
                    $sync();

                    continue;
                }
                if ($to === 'purged' && empty(($step['input'] ?? [])['retentionSatisfied'])) {
                    $fail(BridgeCommon::conflict('party.retention_unmet', 'The retention condition for purge does not hold.'));
                    $sync();

                    continue;
                }
                $row['status'] = $to;
                $row['status_actor'] = $actor;
                $row['status_changed_at'] = $now;
                $row['updated_at'] = $now;
                $row['updated_by'] = $actor;
                $row['revision'] = $row['revision'] + 1;
                if ($to === 'anonymised') {
                    $row['name'] = '';
                    $row['anonymised_at'] = $now;
                }
                if ($to === 'purged') {
                    $row['name'] = '';
                    $row['subtype'] = null;
                    $row['purged_at'] = $now;
                }
                $parties[$row['id']] = $row;
                $writes++;
                $subject = $row['id'];
            } elseif ($op === 'grantMembership') {
                $inp = $step['input'] ?? [];
                $container = $parties[$inp['containerParty'] ?? null] ?? null;
                $member = $parties[$inp['memberParty'] ?? null] ?? null;
                if ($container === null || $member === null) {
                    $fail(BridgeCommon::envelope('party.not_found', 'not-found', 'Both parties of a membership must exist.'));
                    $sync();

                    continue;
                }
                if (! self::relationshipOk($inp['relationship'] ?? null)) {
                    $fail(BridgeCommon::validation('party.relationship_invalid', 'That relationship is outside the bounded vocabulary.'));
                    $sync();

                    continue;
                }
                $vf = $inp['validFrom'] ?? null;
                $vt = $inp['validTo'] ?? null;
                if ($vf !== null && $vt !== null && $vt <= $vf) {
                    $fail(BridgeCommon::validation('party.invalid_window', 'The validity window closes before it opens.'));
                    $sync();

                    continue;
                }
                $mid = BridgeCommon::nextId(array_values($memberships));
                $mr = self::membershipDefaults();
                $mr = array_merge($mr, [
                    'id' => $mid, 'container_party_id' => $container['id'],
                    'member_party_id' => $member['id'],
                    'relationship' => $inp['relationship'],
                    'role_in_context' => $inp['roleInContext'] ?? null,
                    'valid_from' => $vf, 'valid_to' => $vt, 'status' => 'active',
                    'revision' => 1, 'granted_by' => $actor, 'granted_at' => $now,
                    'created_at' => $now, 'created_by' => $actor,
                    'updated_at' => $now, 'updated_by' => $actor,
                ]);
                $memberships[$mid] = $mr;
                $writes++;
                $lastMembership = $mid;
            } elseif ($op === 'revokeMembership') {
                $mr = $memberships[$step['membership'] ?? null] ?? null;
                if ($mr === null) {
                    $fail(BridgeCommon::envelope('party.membership_not_found', 'not-found', 'That membership does not exist.'));
                    $sync();

                    continue;
                }
                $exp = $step['expectedRevision'] ?? null;
                if ($exp !== null && $exp !== $mr['revision']) {
                    $fail(BridgeCommon::conflict('party.revision_conflict', 'The membership has changed since it was read.'));
                    $sync();

                    continue;
                }
                if ($mr['status'] === 'revoked') {
                    $fail(BridgeCommon::conflict('party.membership_revoked', 'That membership is already revoked.'));
                    $sync();

                    continue;
                }
                $mr['status'] = 'revoked';
                $mr['revoked_by'] = $actor;
                $mr['revoked_at'] = $now;
                $mr['updated_at'] = $now;
                $mr['updated_by'] = $actor;
                $mr['revision'] = $mr['revision'] + 1;
                $memberships[$mr['id']] = $mr;
                $writes++;
                $lastMembership = $mr['id'];
            } elseif ($op === 'actOnBehalf') {
                $row = $parties[$step['party'] ?? null] ?? null;
                if ($row === null) {
                    $fail(BridgeCommon::envelope('party.not_found', 'not-found', 'That party does not exist.'));
                    $sync();

                    continue;
                }
                $actorParty = null;
                if (is_string($actor) && str_starts_with($actor, 'principal:')) {
                    $suffix = substr($actor, strlen('principal:'));
                    foreach ($links as $l) {
                        if ((string) ($l['principal_id'] ?? '') === $suffix) {
                            $actorParty = $l['party_id'];
                            break;
                        }
                    }
                }
                $live = false;
                if ($actorParty !== null) {
                    foreach ($memberships as $m) {
                        if (($m['container_party_id'] ?? null) === $row['id']
                            && ($m['member_party_id'] ?? null) === $actorParty
                            && in_array($m['relationship'] ?? null, ['guardian-of', 'member-of'], true)
                            && ($m['status'] ?? null) === 'active'
                            && (($m['valid_from'] ?? null) === null || $m['valid_from'] <= $now)
                            && (($m['valid_to'] ?? null) === null || $m['valid_to'] > $now)) {
                            $live = true;
                            break;
                        }
                    }
                }
                if (! $live) {
                    $denials++;
                    $subject = $row['id'];
                    $lastDelegation = ['actor' => $actor, 'on_behalf_of_party_id' => $row['id'], 'applied' => false];
                    $fail(BridgeCommon::envelope('party.delegation_denied', 'forbidden', 'No live relationship grants acting for that party.'));
                    $sync();

                    continue;
                }
                $row['name'] = ($step['input'] ?? [])['name'] ?? $row['name'];
                $row['updated_at'] = $now;
                $row['updated_by'] = $actor;
                $row['revision'] = $row['revision'] + 1;
                $parties[$row['id']] = $row;
                $writes++;
                $lastDelegation = ['actor' => $actor, 'on_behalf_of_party_id' => $row['id'], 'applied' => true];
                $subject = $row['id'];
            } elseif ($op === 'updateParty') {
                $row = $parties[$step['party'] ?? null] ?? null;
                if ($row === null) {
                    $fail(BridgeCommon::envelope('party.not_found', 'not-found', 'That party does not exist.'));
                    $sync();

                    continue;
                }
                $inp = $step['input'] ?? [];
                if (array_key_exists('isTenant', $inp) && ! empty($inp['isTenant']) !== ! empty($row['is_tenant'])) {
                    $fail(BridgeCommon::validation('party.scope_immutable', "A party's scope identity cannot change by ordinary update."));
                    $sync();

                    continue;
                }
                if (array_key_exists('name', $inp) && in_array($row['status'], ['anonymised', 'purged'], true)) {
                    $fail(BridgeCommon::conflict('party.immutable_tombstone', 'An anonymised or purged party cannot be edited.'));
                    $sync();

                    continue;
                }
                if (array_key_exists('name', $inp)) {
                    $row['name'] = $inp['name'];
                }
                $row['updated_at'] = $now;
                $row['updated_by'] = $actor;
                $row['revision'] = $row['revision'] + 1;
                $parties[$row['id']] = $row;
                $writes++;
                $subject = $row['id'];
            } else {
                throw new \RuntimeException('unknown party op: '.var_export($op, true));
            }
            $sync();
        }

        $result = [];
        if ($subject !== null && isset($parties[$subject])) {
            $result['party'] = $parties[$subject];
            $result['link'] = $links[$subject] ?? null;
        }
        $sortedParties = $parties;
        ksort($sortedParties);
        $result['parties'] = array_values($sortedParties);
        $result['parties_total'] = count($parties);
        $result['links_total'] = count($links);
        if ($lastMembership !== null && isset($memberships[$lastMembership])) {
            $result['membership'] = $memberships[$lastMembership];
        }
        $sortedMemberships = $memberships;
        ksort($sortedMemberships);
        $result['memberships'] = array_values($sortedMemberships);
        $result['memberships_total'] = count($memberships);
        if ($lastDelegation !== null) {
            $result['delegation'] = $lastDelegation;
        }
        $result['denials'] = $denials;
        $result['writes'] = $writes;
        if ($firstError !== null) {
            $result['error'] = $firstError;
        }

        return $result;
    }
}
