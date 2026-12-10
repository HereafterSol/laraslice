<?php

namespace LaraSlice\Tests\Feature\Slices;

use Illuminate\Support\Facades\Schema;
use LaraSlice\Slices\Party\Exceptions\PartyException;
use LaraSlice\Slices\Party\Models\Party;
use LaraSlice\Slices\Party\Models\PartyMembership;
use LaraSlice\Slices\Party\Services\PartyActivationService;
use LaraSlice\Slices\Party\Services\PartyGate;
use LaraSlice\Slices\Party\Services\PartyService;
use LaraSlice\Slices\Users\Models\User;
use LaraSlice\Tests\TestCase;

/**
 * Framework Party slice (SliceContract declaration 0.1.0): the
 * spec's invariants at the service layer — P-I1 no credentials,
 * P-I2 1:1 link, P-I3 no cascades (RESTRICT), P-I4/P-I5 delegation,
 * P-I7 tombstones, Mode A inertness, activation/backfill.
 */
class PartySliceTest extends TestCase
{
    private function user(string $email): User
    {
        return User::create(['name' => 'P '.$email, 'email' => $email, 'password' => 'secret']);
    }

    public function test_mode_a_is_inert_no_party_for_new_users(): void
    {
        $this->assertFalse(PartyGate::enabled());
        $user = $this->user('a@example.test');
        $this->assertSame(0, Party::count());
        $this->assertNull(PartyService::partyForPrincipal($user->id));
    }

    public function test_organization_cannot_link_to_a_principal(): void
    {
        $user = $this->user('b@example.test');
        try {
            PartyService::createParty(['type' => 'organization', 'name' => 'Org', 'principalId' => $user->id], 'principal:1');
            $this->fail('expected party.link_requires_person');
        } catch (PartyException $e) {
            $this->assertSame('party.link_requires_person', $e->errorCode);
        }
        // Atomic: the failed create left no orphan party behind.
        $this->assertSame(0, Party::count());
    }

    public function test_principal_link_is_one_to_one(): void
    {
        $user = $this->user('c@example.test');
        PartyService::createParty(['type' => 'person', 'name' => 'One', 'principalId' => $user->id], 'principal:1');
        try {
            PartyService::createParty(['type' => 'person', 'name' => 'Two', 'principalId' => $user->id], 'principal:1');
            $this->fail('expected party.link_conflict');
        } catch (PartyException $e) {
            $this->assertSame('party.link_conflict', $e->errorCode);
        }
        $this->assertSame(1, Party::count());
    }

    public function test_purge_requires_deactivation_anonymisation_and_retention(): void
    {
        $party = PartyService::createParty(['type' => 'person', 'name' => 'Life'], 'principal:1');
        try {
            PartyService::transition($party, 'purged', 'principal:1', null, true);
            $this->fail('expected party.illegal_transition');
        } catch (PartyException $e) {
            $this->assertSame('party.illegal_transition', $e->errorCode);
        }
        PartyService::transition($party, 'deactivated', 'principal:1');
        PartyService::transition($party, 'anonymised', 'principal:1');
        $this->assertSame('', $party->name);
        try {
            PartyService::transition($party, 'purged', 'principal:1');
            $this->fail('expected party.retention_unmet');
        } catch (PartyException $e) {
            $this->assertSame('party.retention_unmet', $e->errorCode);
        }
        PartyService::transition($party, 'purged', 'principal:1', null, true);
        $this->assertSame('purged', $party->status);
    }

    public function test_tombstone_cannot_be_edited_and_tenant_flag_is_immutable(): void
    {
        $party = PartyService::createParty(['type' => 'organization', 'name' => 'Org', 'isTenant' => true], 'principal:1');
        try {
            PartyService::updateParty($party, ['isTenant' => false], 'principal:1');
            $this->fail('expected party.scope_immutable');
        } catch (PartyException $e) {
            $this->assertSame('party.scope_immutable', $e->errorCode);
        }
        PartyService::transition($party, 'deactivated', 'principal:1');
        PartyService::transition($party, 'anonymised', 'principal:1');
        try {
            PartyService::updateParty($party, ['name' => 'Nope'], 'principal:1');
            $this->fail('expected party.immutable_tombstone');
        } catch (PartyException $e) {
            $this->assertSame('party.immutable_tombstone', $e->errorCode);
        }
    }

    public function test_membership_vocabulary_window_and_revocation(): void
    {
        $family = PartyService::createParty(['type' => 'organization', 'subtype' => 'family', 'name' => 'Fam'], 'principal:1');
        $child = PartyService::createParty(['type' => 'person', 'name' => 'Kid'], 'principal:1');
        try {
            PartyService::grantMembership($family, $child, 'boss-of-everything', 'principal:1');
            $this->fail('expected party.relationship_invalid');
        } catch (PartyException $e) {
            $this->assertSame('party.relationship_invalid', $e->errorCode);
        }
        $edge = PartyService::grantMembership($family, $child, 'child-of', 'principal:1', 'eldest', now(), now()->addYear());
        $this->assertTrue($edge->isLive());
        PartyService::revokeMembership($edge, 'principal:1');
        $this->assertFalse($edge->isLive());
        $this->assertSame('revoked', $edge->status);
        $this->assertNotNull(PartyMembership::find($edge->id)); // revoked, not deleted
    }

    public function test_delegation_requires_a_live_relationship(): void
    {
        $guardian = $this->user('g@example.test');
        $guardianParty = PartyService::createParty(['type' => 'person', 'name' => 'G', 'principalId' => $guardian->id], 'principal:1');
        $ward = PartyService::createParty(['type' => 'person', 'name' => 'W'], 'principal:1');
        $family = PartyService::createParty(['type' => 'organization', 'subtype' => 'family', 'name' => 'Fam'], 'principal:1');
        PartyService::grantMembership($family, $guardianParty, 'guardian-of', 'principal:1');

        try {
            PartyService::actOnBehalf($guardian, $ward);
            $this->fail('expected party.delegation_denied');
        } catch (PartyException $e) {
            $this->assertSame('party.delegation_denied', $e->errorCode);
        }

        $edge = PartyService::grantMembership($ward, $guardianParty, 'guardian-of', 'principal:1');
        $stamp = PartyService::actOnBehalf($guardian, $ward);
        $this->assertSame($ward->id, $stamp['on_behalf_of_party_id']);

        PartyService::revokeMembership($edge, 'principal:1');
        try {
            PartyService::actOnBehalf($guardian, $ward);
            $this->fail('expected party.delegation_denied after revoke');
        } catch (PartyException $e) {
            $this->assertSame('party.delegation_denied', $e->errorCode);
        }
    }

    public function test_deleting_a_linked_user_is_restricted_not_cascaded(): void
    {
        $user = $this->user('d@example.test');
        PartyService::createParty(['type' => 'person', 'name' => 'Linked', 'principalId' => $user->id], 'principal:1');
        // SQLite enforces FKs only with the pragma on (MySQL/MariaDB always enforce).
        \Illuminate\Support\Facades\DB::statement('PRAGMA foreign_keys = ON');
        $this->expectException(\Illuminate\Database\QueryException::class);
        \Illuminate\Support\Facades\DB::table('users')->where('id', $user->id)->delete();
    }

    public function test_activation_backfills_idempotently_and_deactivation_keeps_data(): void
    {
        $u1 = $this->user('e@example.test');
        $u2 = $this->user('f@example.test');
        $first = PartyActivationService::activate();
        $this->assertTrue(PartyGate::enabled());
        $this->assertSame(2, $first['backfilled']);
        $this->assertNotNull(PartyService::partyForPrincipal($u1->id));
        $this->assertNotNull(PartyService::partyForPrincipal($u2->id));

        $second = PartyActivationService::backfill();
        $this->assertSame(0, $second['backfilled']); // idempotent

        PartyActivationService::deactivate();
        $this->assertFalse(PartyGate::enabled());
        $this->assertSame(2, Party::count()); // deactivation never deletes
    }

    public function test_party_tables_hold_no_credential_columns(): void
    {
        foreach (['parties', 'party_principals', 'party_memberships'] as $table) {
            $columns = Schema::getColumnListing($table);
            foreach ($columns as $column) {
                $this->assertStringNotContainsString('password', $column, "{$table}.{$column}");
                $this->assertStringNotContainsString('secret', $column, "{$table}.{$column}");
                $this->assertStringNotContainsString('token', $column, "{$table}.{$column}");
            }
        }
    }
}
