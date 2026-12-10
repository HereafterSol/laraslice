<?php

namespace LaraSlice\Tests\Feature\Slices;

use LaraSlice\Slices\Users\Exceptions\UserLifecycleException;
use LaraSlice\Slices\Users\Models\User;
use LaraSlice\Slices\Users\Services\UserLifecycleService;
use LaraSlice\Tests\TestCase;

/**
 * B12: the Users lifecycle state machine (slices/users spec.md
 * §2/§3) as implemented by UserLifecycleService. Every rejection is
 * asserted to leave status, revision and stamps untouched.
 */
class UserLifecycleTest extends TestCase
{
    private UserLifecycleService $machine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->machine = new UserLifecycleService;
    }

    private function principalIn(string $status, array $attributes = []): User
    {
        return $this->makeUser(array_merge(['status' => $status], $attributes));
    }

    /** Assert the callable rejects with the given code/category and the row is byte-identical afterwards. */
    private function assertRejected(User $user, callable $attempt, string $code, string $category): void
    {
        $before = $user->fresh()->getAttributes();
        try {
            $attempt();
            $this->fail("Expected UserLifecycleException {$code}, none was thrown.");
        } catch (UserLifecycleException $e) {
            $this->assertSame($code, $e->errorCode);
            $this->assertSame($category, $e->category);
        }
        $this->assertSame($before, $user->fresh()->getAttributes(), 'A rejected transition changed the row.');
    }

    // ---- Legal transitions -------------------------------------------------

    public function test_invited_to_active_by_subject_sets_instants_and_revision(): void
    {
        $user = $this->principalIn('invited');

        $result = $this->machine->transition($user, 'active', $user);

        $this->assertSame('active', $result->status);
        $this->assertNotNull($result->activated_at);
        $this->assertNotNull($result->invited_at, 'invited_at is backfilled once from creation (R9)');
        $this->assertTrue($result->invited_at->equalTo($user->created_at));
        $this->assertSame(2, $result->revision);
        $this->assertSame('principal:'.$user->id, $result->status_actor);
        $this->assertNotNull($result->status_changed_at);
    }

    public function test_invited_to_active_by_privileged(): void
    {
        $user = $this->principalIn('invited');

        $result = $this->machine->transition($user, 'active', $this->makeSuperAdmin());

        $this->assertSame('active', $result->status);
        $this->assertNotNull($result->activated_at);
    }

    public function test_suspend_and_reinstate_by_privileged(): void
    {
        $admin = $this->makeSuperAdmin();
        $user = $this->principalIn('active');

        $suspended = $this->machine->transition($user, 'suspended', $admin);
        $this->assertSame('suspended', $suspended->status);
        $this->assertSame(2, $suspended->revision);

        $reinstated = $this->machine->transition($suspended, 'active', $admin);
        $this->assertSame('active', $reinstated->status);
        $this->assertSame(3, $reinstated->revision);
    }

    public function test_deactivation_from_each_live_state(): void
    {
        $admin = $this->makeSuperAdmin();
        foreach (['invited', 'active', 'suspended'] as $from) {
            $user = $this->principalIn($from);
            $actor = $from === 'active' ? $user : $admin; // subject self-closure + privileged paths
            $result = $this->machine->transition($user, 'deactivated', $actor);
            $this->assertSame('deactivated', $result->status, "deactivate from {$from}");
        }
    }

    public function test_reactivation_does_not_rewrite_activated_at(): void
    {
        $first = now()->subDays(10);
        $user = $this->principalIn('deactivated', ['activated_at' => $first]);

        $result = $this->machine->transition($user, 'active', $user);

        $this->assertSame('active', $result->status);
        $this->assertSame($first->format('Y-m-d H:i:s'), $result->activated_at->format('Y-m-d H:i:s'),
            'activated_at is set once (R9)');
    }

    public function test_anonymise_tombstones_key_and_scrubs_profile(): void
    {
        $user = $this->principalIn('deactivated', ['avatar_url' => 'https://example.test/a.png']);
        $user->detail()->create([
            'employee_id' => 'EMP-1', 'department' => 'IT', 'designation' => 'Dev',
            'cnic' => '35202-1234567-1', 'dob' => '1990-01-01', 'address' => 'Somewhere',
        ]);
        $originalEmail = $user->email;

        $result = $this->machine->transition($user, 'anonymised', $this->makeSuperAdmin());

        $this->assertSame('anonymised', $result->status);
        $this->assertNotNull($result->anonymised_at);
        $this->assertSame(UserLifecycleService::tombstoneIdentityKey($user->id), $result->email,
            'identity_key becomes the deterministic id-derived tombstone (R6)');
        $this->assertNotSame($originalEmail, $result->email);
        $this->assertStringNotContainsString($originalEmail, $result->email);
        $this->assertSame('', $result->name, 'display name scrubbed to empty');
        $this->assertNull($result->avatar_url);

        $detail = $result->detail;
        $this->assertNotNull($detail, 'profile row is scrubbed in place, not deleted (R6)');
        foreach (['employee_id', 'department', 'designation', 'cnic', 'dob', 'address'] as $field) {
            $this->assertNull($detail->{$field}, "profile field {$field} scrubbed");
        }
        $this->assertSame(2, $detail->revision, 'profile modification increments its revision (R4)');
    }

    public function test_anonymise_by_system_actor(): void
    {
        $user = $this->principalIn('deactivated');

        $result = $this->machine->transition($user, 'anonymised', null, null, true);

        $this->assertSame('anonymised', $result->status);
        $this->assertSame('system', $result->status_actor);
    }

    public function test_purge_with_condition_met_yields_exact_tombstone(): void
    {
        $this->app['config']->set('laraslice.users.purge_retention', ['min_anonymised_days' => 30]);

        $user = $this->principalIn('anonymised', [
            'email' => UserLifecycleService::tombstoneIdentityKey(0), // replaced below
            'invited_at' => now()->subDays(90),
            'activated_at' => now()->subDays(80),
            'anonymised_at' => now()->subDays(40),
            'erasure_entry_id' => 42,
        ]);
        $user->forceFill(['email' => UserLifecycleService::tombstoneIdentityKey($user->id)])->save();
        $user->detail()->create(['employee_id' => 'EMP-9']);
        $createdAt = $user->created_at;

        $result = $this->machine->transition($user, 'purged', null, null, true);

        $this->assertSame('purged', $result->status);
        $this->assertNotNull($result->purged_at);
        foreach (['name', 'email', 'password', 'avatar_url'] as $payload) {
            $this->assertNull($result->{$payload}, "payload column {$payload} is NULL on the tombstone (R7)");
        }
        // Non-payload survivors: lifecycle instants, erasure reference, creation provenance.
        $this->assertTrue($result->invited_at->equalTo($user->invited_at));
        $this->assertTrue($result->activated_at->equalTo($user->activated_at));
        $this->assertTrue($result->anonymised_at->equalTo($user->anonymised_at));
        $this->assertSame(42, $result->erasure_entry_id);
        $this->assertTrue($result->created_at->equalTo($createdAt));
        $this->assertNull($result->detail, 'profile row is deleted outright by purge (R7)');
        $this->assertSame(2, $result->revision);
    }

    public function test_purged_identity_key_can_be_re_registered_as_new_principal(): void
    {
        $this->app['config']->set('laraslice.users.purge_retention', fn (User $u) => true);

        $user = $this->principalIn('deactivated');
        $originalEmail = $user->email;
        $admin = $this->makeSuperAdmin();
        $anonymised = $this->machine->transition($user, 'anonymised', $admin);
        $purged = $this->machine->transition($anonymised, 'purged', $admin);
        $this->assertNull($purged->email, 'purge releases the identity key (R2)');

        $new = $this->makeUser(['email' => $originalEmail]);

        $this->assertNotSame($purged->id, $new->id, 're-registration is a NEW principal with a NEW id');
        $this->assertSame($originalEmail, $new->email);
    }

    // ---- Illegal transitions ------------------------------------------------

    public function test_illegal_transitions_are_rejected_and_change_nothing(): void
    {
        $admin = $this->makeSuperAdmin();
        $cases = [
            ['active', 'anonymised'],
            ['active', 'purged'],
            ['anonymised', 'active'],
            ['purged', 'active'],
            ['purged', 'purged'],
            ['suspended', 'purged'],
            ['invited', 'suspended'],
            ['invited', 'purged'],
        ];
        foreach ($cases as [$from, $to]) {
            $user = $this->principalIn($from);
            $this->assertRejected($user, fn () => $this->machine->transition($user, $to, $admin),
                'users.illegal_transition', 'conflict');
        }
    }

    // ---- Actor rules ----------------------------------------------------------

    public function test_subject_cannot_suspend_themselves_and_stranger_cannot_suspend(): void
    {
        $user = $this->principalIn('active');
        $this->assertRejected($user, fn () => $this->machine->transition($user, 'suspended', $user),
            'users.actor_not_permitted', 'forbidden');

        $stranger = $this->makeUser();
        $this->assertRejected($user, fn () => $this->machine->transition($user, 'suspended', $stranger),
            'users.actor_not_permitted', 'forbidden');
    }

    public function test_subject_cannot_anonymise_themselves_directly(): void
    {
        $user = $this->principalIn('deactivated');
        $this->assertRejected($user, fn () => $this->machine->transition($user, 'anonymised', $user),
            'users.actor_not_permitted', 'forbidden');
    }

    public function test_unresolvable_actor_fails_closed_with_pinned_message(): void
    {
        $user = $this->principalIn('invited');
        $before = $user->fresh()->getAttributes();
        try {
            $this->machine->transition($user, 'active', null);
            $this->fail('Expected actor.unresolvable, none was thrown.');
        } catch (UserLifecycleException $e) {
            $this->assertSame('actor.unresolvable', $e->errorCode);
            $this->assertSame('unauthenticated', $e->category);
            $this->assertSame("The operation's actor cannot be resolved.", $e->getMessage());
        }
        $this->assertSame($before, $user->fresh()->getAttributes());
    }

    // ---- Revision discipline (R4) --------------------------------------------

    public function test_stale_expected_revision_is_a_conflict_and_changes_nothing(): void
    {
        $user = $this->principalIn('active'); // revision 1
        $this->assertRejected($user,
            fn () => $this->machine->transition($user, 'suspended', $this->makeSuperAdmin(), 99),
            'users.stale_revision', 'conflict');
    }

    public function test_matching_expected_revision_succeeds(): void
    {
        $user = $this->principalIn('active');

        $result = $this->machine->transition($user, 'suspended', $this->makeSuperAdmin(), 1);

        $this->assertSame('suspended', $result->status);
        $this->assertSame(2, $result->revision);
    }

    // ---- Purge gating (R7) -----------------------------------------------------

    public function test_purge_without_declared_retention_condition_is_rejected(): void
    {
        // No laraslice.users.purge_retention is declared by default.
        $this->assertFalse(UserLifecycleService::retentionDeclared());
        $user = $this->principalIn('anonymised', ['anonymised_at' => now()->subYear()]);
        $user->detail()->create(['employee_id' => 'EMP-2']);

        $this->assertRejected($user, fn () => $this->machine->transition($user, 'purged', $this->makeSuperAdmin()),
            'users.purge_gate', 'conflict');
        $this->assertNotNull($user->fresh()->detail, 'profile survives a gated purge attempt');
    }

    public function test_purge_with_declared_but_unmet_condition_is_rejected(): void
    {
        $this->app['config']->set('laraslice.users.purge_retention', ['min_anonymised_days' => 30]);
        $user = $this->principalIn('anonymised', ['anonymised_at' => now()->subDays(5)]);

        $this->assertRejected($user, fn () => $this->machine->transition($user, 'purged', null, null, true),
            'users.purge_gate', 'conflict');
    }
}
