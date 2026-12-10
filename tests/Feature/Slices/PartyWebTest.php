<?php

namespace LaraSlice\Tests\Feature\Slices;

use LaraSlice\Slices\Party\Models\Party;
use LaraSlice\Slices\Party\Services\PartyService;
use LaraSlice\Tests\TestCase;

/**
 * Party slice — admin web UI (UI rebuild S1). Party previously
 * had no surface at all.
 */
class PartyWebTest extends TestCase
{
    public function test_directory_requires_party_view(): void
    {
        $this->get('/parties')->assertRedirect();
        $this->actingAs($this->makeUser())->get('/parties')->assertForbidden();
    }

    public function test_directory_and_record_render(): void
    {
        $org = PartyService::createParty(['type' => 'organization', 'name' => 'Acme Org'], 'principal:1');
        $viewer = $this->makeUserWithPermissions(['party.view']);
        $this->actingAs($viewer)->get('/parties')->assertOk()->assertSee('Acme Org');
        $this->actingAs($viewer)->get('/parties/'.$org->id)->assertOk()->assertSee('Memberships')->assertSee('Linked login');
    }

    public function test_create_flow_and_lifecycle_transition(): void
    {
        $manager = $this->makeUserWithPermissions(['party.view', 'party.manage']);
        $response = $this->actingAs($manager)->post('/parties', ['type' => 'person', 'name' => 'New Person']);
        $party = Party::where('name', 'New Person')->first();
        $this->assertNotNull($party);
        $response->assertRedirect('/parties/'.$party->id);

        $this->actingAs($manager)->post('/parties/'.$party->id.'/transition', ['to' => 'suspended'])->assertSessionHas('success');
        $this->assertSame('suspended', $party->fresh()->status);
    }

    public function test_illegal_transition_is_rejected(): void
    {
        $party = PartyService::createParty(['type' => 'person', 'name' => 'P'], 'principal:1');
        $manager = $this->makeUserWithPermissions(['party.view', 'party.manage']);
        $this->actingAs($manager)->post('/parties/'.$party->id.'/transition', ['to' => 'purged'])->assertSessionHasErrors();
        $this->assertSame('active', $party->fresh()->status);
    }
}
