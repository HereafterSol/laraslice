<?php

namespace LaraSlice\Slices\Party\Services;

use Illuminate\Support\Facades\DB;
use LaraSlice\Core\Audit\AuditLogger;
use LaraSlice\Slices\Party\Exceptions\PartyException;
use LaraSlice\Slices\Party\Models\Party;
use LaraSlice\Slices\Party\Models\PartyMembership;
use LaraSlice\Slices\Party\Models\PartyPrincipal;
// KNOWN-DEFERRED boundary coupling (owner hybrid decision,
// 10 Dec 2026): Party→Users imports stay until the identity
// decision at INSANIFI start. See SliceBoundaryTest deferrals.
use LaraSlice\Slices\Users\Models\User;

/**
 * The Party domain service — the framework expression of the
 * SliceContract Party spec (declaration 0.1.0). Every rejection
 * throws a PartyException carrying the registered error code; every
 * mutation is one transaction; creation-with-link is atomic (P-R2).
 */
class PartyService
{
    /**
     * Create a party, optionally linked to a principal (Person
     * only, 1:1). One transaction: a failed link leaves no orphan.
     *
     * @param  array{type:string, name:string, subtype?:?string, isTenant?:bool, principalId?:?int}  $input
     */
    public static function createParty(array $input, string $actor): Party
    {
        $type = $input['type'] ?? null;
        if (! in_array($type, ['person', 'organization'], true)) {
            throw PartyException::validation('party.invalid_type', 'Party type must be person or organization.');
        }
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '') {
            throw PartyException::validation('party.invalid_type', 'Party name is required.');
        }
        $principalId = $input['principalId'] ?? null;

        return DB::transaction(function () use ($type, $name, $input, $principalId, $actor) {
            if ($principalId !== null) {
                if ($type !== 'person') {
                    throw PartyException::validation('party.link_requires_person', 'Only a Person party can be linked to a principal.');
                }
                if (PartyPrincipal::where('principal_id', $principalId)->exists()) {
                    throw PartyException::conflict('party.link_conflict', 'That principal is already linked to a party.');
                }
            }

            $party = Party::create([
                'type' => $type,
                'subtype' => $input['subtype'] ?? null,
                'name' => $name,
                'status' => 'active',
                'is_tenant' => (bool) ($input['isTenant'] ?? false),
                'status_actor' => $actor,
                'status_changed_at' => now(),
                'revision' => 1,
            ]);

            if ($principalId !== null) {
                PartyPrincipal::create([
                    'party_id' => $party->id,
                    'principal_id' => $principalId,
                    'revision' => 1,
                ]);
            }

            return $party;
        });
    }

    /** Registration/activation helper: Person party + link for a principal. */
    public static function createPersonPartyForPrincipal(User $user, string $actor): ?Party
    {
        if (! PartyGate::enabled()) {
            return null;
        }
        if (PartyPrincipal::where('principal_id', $user->id)->exists()) {
            return PartyPrincipal::where('principal_id', $user->id)->first()?->party;
        }

        return self::createParty([
            'type' => 'person',
            'name' => $user->name,
            'principalId' => $user->id,
        ], $actor);
    }

    /** The party linked to a principal, or null (Mode A / Mode C shape). */
    public static function partyForPrincipal(int $principalId): ?Party
    {
        return PartyPrincipal::where('principal_id', $principalId)->first()?->party;
    }

    /**
     * A lifecycle transition with optimistic concurrency. Purge is
     * legal only from anonymised AND when the retention condition
     * holds — the condition is governance, enforced here (P-R3).
     */
    public static function transition(Party $party, string $to, string $actor, ?int $expectedRevision = null, bool $retentionSatisfied = false): Party
    {
        $from = $party->status;
        $legal = Party::TRANSITIONS[$from] ?? [];
        if (! in_array($to, $legal, true)) {
            throw PartyException::conflict('party.illegal_transition', "A party cannot move from {$from} to {$to}.");
        }
        if ($expectedRevision !== null && $expectedRevision !== $party->revision) {
            throw PartyException::conflict('party.revision_conflict', 'That party has changed since you loaded it. Reload and try again.');
        }
        if ($to === 'purged' && ! $retentionSatisfied) {
            throw PartyException::conflict('party.retention_unmet', 'The retention condition for purge has not been satisfied.');
        }

        return DB::transaction(function () use ($party, $to, $actor) {
            if ($to === 'anonymised') {
                // Scrubbed exactly as the reference runtime does:
                // the name goes empty; subtype survives until purge.
                $party->name = '';
                $party->anonymised_at = now();
            }
            if ($to === 'purged') {
                $party->name = '';
                $party->subtype = null;
                $party->purged_at = now();
            }
            $party->status = $to;
            $party->status_actor = $actor;
            $party->status_changed_at = now();
            $party->revision = $party->revision + 1;
            $party->save();

            return $party;
        });
    }

    /**
     * Grant a membership edge. Core vocabulary or a namespaced
     * extension; anything else is rejected (P-R4). role_in_context
     * is descriptive only and is stored as text, never consulted
     * for authorisation.
     */
    public static function grantMembership(Party $container, Party $member, string $relationship, string $actor, ?string $roleInContext = null, ?\DateTimeInterface $validFrom = null, ?\DateTimeInterface $validTo = null): PartyMembership
    {
        if (! PartyMembership::relationshipIsValid($relationship)) {
            throw PartyException::validation('party.relationship_invalid', 'That relationship is not in the vocabulary.');
        }
        if ($validFrom !== null && $validTo !== null && $validTo <= $validFrom) {
            throw PartyException::validation('party.invalid_window', 'A membership window must open before it closes.');
        }

        return PartyMembership::create([
            'container_party_id' => $container->id,
            'member_party_id' => $member->id,
            'relationship' => $relationship,
            'role_in_context' => $roleInContext,
            'valid_from' => $validFrom,
            'valid_to' => $validTo,
            'status' => 'active',
            'granted_by' => $actor,
            'granted_at' => now(),
            'revision' => 1,
        ]);
    }

    /** Revoke an edge — a state change with stamps, never a delete. */
    public static function revokeMembership(PartyMembership $membership, string $actor, ?int $expectedRevision = null): PartyMembership
    {
        if ($membership->status !== 'active') {
            throw PartyException::conflict('party.membership_revoked', 'That membership has already been revoked.');
        }
        if ($expectedRevision !== null && $expectedRevision !== $membership->revision) {
            throw PartyException::conflict('party.revision_conflict', 'That membership has changed since you loaded it. Reload and try again.');
        }
        $membership->status = 'revoked';
        $membership->revoked_by = $actor;
        $membership->revoked_at = now();
        $membership->revision = $membership->revision + 1;
        $membership->save();

        return $membership;
    }

    /**
     * Delegation (spec §5): the actor may act on behalf of the
     * target party only through a LIVE relationship that can carry
     * delegation. A denial writes nothing except the audit record
     * and throws party.delegation_denied (P-I4/P-I5).
     *
     * @return array{actor:string, subject:int, on_behalf_of_party_id:int}
     */
    public static function actOnBehalf(User $actorUser, Party $target, ?\DateTimeInterface $at = null): array
    {
        $at ??= now();
        $actorParty = self::partyForPrincipal($actorUser->id);

        // Reference semantics (spec §5): the actor's party must be
        // the MEMBER side of a live delegating edge whose container
        // is the target party. Acting for oneself is not delegation
        // and is not granted by this operation.
        $allowed = false;
        if ($actorParty !== null) {
            $edges = PartyMembership::where('status', 'active')
                ->whereIn('relationship', PartyMembership::DELEGATING_RELATIONSHIPS)
                ->where('container_party_id', $target->id)
                ->where('member_party_id', $actorParty->id)
                ->get();
            $allowed = $edges->contains(fn (PartyMembership $edge) => $edge->isLive($at));
        }

        if (! $allowed) {
            AuditLogger::record([
                'slice' => 'party',
                'action' => 'party.delegation_denied',
                'entity_type' => 'party',
                'entity_id' => $target->id,
                'metadata' => [
                    'actor_party_id' => $actorParty?->id,
                    'on_behalf_of_party_id' => $target->id,
                ],
            ]);
            throw PartyException::forbidden('party.delegation_denied', 'No live relationship lets this actor act for that party.');
        }

        return [
            'actor' => 'principal:'.$actorUser->id,
            'subject' => $target->id,
            'on_behalf_of_party_id' => $target->id,
        ];
    }

    /**
     * Ordinary profile update. is_tenant is scope identity (C7
     * rule 8): immutable through this path (P-R5). Tombstones are
     * immutable (P-I7).
     *
     * @param  array{name?:string, subtype?:?string, isTenant?:bool}  $input
     */
    public static function updateParty(Party $party, array $input, string $actor): Party
    {
        if (in_array($party->status, ['anonymised', 'purged'], true)) {
            throw PartyException::conflict('party.immutable_tombstone', 'An anonymised or purged party cannot be edited.');
        }
        if (array_key_exists('isTenant', $input) && (bool) $input['isTenant'] !== (bool) $party->is_tenant) {
            throw PartyException::validation('party.scope_immutable', 'Tenant identity cannot change through an ordinary update.');
        }
        if (array_key_exists('name', $input)) {
            $party->name = (string) $input['name'];
        }
        if (array_key_exists('subtype', $input)) {
            $party->subtype = $input['subtype'];
        }
        $party->revision = $party->revision + 1;
        $party->save();

        return $party;
    }
}
