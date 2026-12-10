<?php

namespace LaraSlice\Tests\Feature\Security;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LaraSlice\Slices\Roles\Contracts\RoleFormBusinessObject;
use LaraSlice\Slices\Roles\Models\Role;
use LaraSlice\Slices\Roles\Services\RoleSliceService;
use LaraSlice\Slices\Users\Contracts\UserFormBusinessObject;
use LaraSlice\Slices\Users\Models\User;
use LaraSlice\Slices\Users\Services\UserSliceService;
use LaraSlice\Tests\TestCase;
use Laravel\Sanctum\Sanctum;

/**
 * Audit B11 (V9, PARTIAL): super-role guards must be symmetric —
 * the same rules for super-admin and super-dev, at the service
 * layer (single source) and therefore at every controller that
 * funnels through it (Roles web + API, Users web + API).
 *
 * Layer-coverage matrix (each cell is exercised below):
 *
 *   operation                layer      super-admin        super-dev
 *   create super role        service    denied / allowed   denied / allowed
 *   create super role        web        denied (403)       denied (403)
 *   create super role        api        denied (403)       —
 *   edit super role          service    denied / allowed   denied / allowed
 *   edit super role          web        denied / allowed   denied / allowed
 *   edit super role          api        —                  denied (403)
 *   delete super role        service    denied for ALL actors (absolute system protection)
 *   delete super role        web        —                  denied (exception, state unchanged)
 *   modify super account     service    denied / allowed   denied / allowed
 *   modify super account     web        —                  denied (403)
 *   assign super role        service    denied / allowed   denied / allowed
 *   assign super role        web        denied (val. err.) denied (403, cross-super)
 *   ordinary role ops        both       unaffected         unaffected
 *
 * "denied" = non-privileged actor; "allowed" = actor holding
 * that very super role. Cross-super cases (holding only the
 * OTHER super role) are denied for edit / modify / assign.
 */
class SuperRoleGuardTest extends TestCase
{
    private function makeSuperDev(): User
    {
        $user = $this->makeUser();
        $role = Role::firstOrCreate(['slug' => 'super-dev'], ['name' => 'Platform Developer']);
        $user->roles()->attach($role->id);

        return $user->fresh();
    }

    private function roleForm(array $attrs = []): RoleFormBusinessObject
    {
        $form = new RoleFormBusinessObject;
        $form->id = $attrs['id'] ?? null;
        $form->name = $attrs['name'] ?? '';
        $form->slug = $attrs['slug'] ?? '';
        $form->description = $attrs['description'] ?? null;
        $form->permissions = $attrs['permissions'] ?? [];
        $form->permissionIds = $attrs['permissionIds'] ?? [];

        return $form;
    }

    private function userForm(array $attrs = []): UserFormBusinessObject
    {
        $form = new UserFormBusinessObject;
        $form->id = $attrs['id'] ?? null;
        $form->name = $attrs['name'] ?? 'Some User';
        $form->email = $attrs['email'] ?? 'someone@example.test';
        $form->password = $attrs['password'] ?? null;
        $form->roles = $attrs['roles'] ?? [];
        $form->roleIds = $attrs['roleIds'] ?? [];

        return $form;
    }

    private function roleService(): RoleSliceService
    {
        return app(RoleSliceService::class);
    }

    private function userService(): UserSliceService
    {
        return app(UserSliceService::class);
    }

    // ------------------------------------------------------------------
    // Service layer — Roles
    // ------------------------------------------------------------------

    public function test_service_non_privileged_actor_cannot_create_super_roles(): void
    {
        Auth::login($this->makeUser());

        foreach (['super-admin', 'super-dev'] as $slug) {
            try {
                $this->roleService()->save($this->roleForm(['name' => 'Clone', 'slug' => $slug]));
                $this->fail("Expected AuthorizationException creating {$slug}");
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
            // Only the seeded row exists; nothing was created.
            $this->assertSame(1, Role::where('slug', $slug)->count());
        }
    }

    public function test_service_super_actor_can_create_a_super_role(): void
    {
        // Provisioning scenario: super-dev does not exist yet; a
        // super-admin holder creates it through the service.
        DB::table('roles')->where('slug', 'super-dev')->delete();
        Auth::login($this->makeSuperAdmin());

        $id = $this->roleService()->save($this->roleForm(['name' => 'Platform Developer', 'slug' => 'super-dev']));

        $this->assertSame('super-dev', Role::findOrFail($id)->slug);
    }

    public function test_service_non_privileged_actor_cannot_edit_super_roles(): void
    {
        Auth::login($this->makeUser());

        foreach (['super-admin', 'super-dev'] as $slug) {
            $role = Role::where('slug', $slug)->firstOrFail();
            try {
                $this->roleService()->save($this->roleForm(['id' => $role->id, 'name' => 'Pwned', 'slug' => $slug]));
                $this->fail("Expected AuthorizationException editing {$slug}");
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
            $this->assertNotSame('Pwned', $role->fresh()->name);
        }
    }

    public function test_service_holders_can_edit_their_own_super_role_but_not_the_other(): void
    {
        $adminRole = Role::where('slug', 'super-admin')->firstOrFail();
        $devRole = Role::where('slug', 'super-dev')->firstOrFail();

        Auth::login($this->makeSuperAdmin());
        $this->roleService()->save($this->roleForm(['id' => $adminRole->id, 'name' => 'Super Administrator II', 'slug' => 'super-admin']));
        $this->assertSame('Super Administrator II', $adminRole->fresh()->name);

        // Cross-super: a super-admin who is not a super-dev is denied.
        try {
            $this->roleService()->save($this->roleForm(['id' => $devRole->id, 'name' => 'Pwned', 'slug' => 'super-dev']));
            $this->fail('Expected AuthorizationException for cross-super edit');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
        $this->assertNotSame('Pwned', $devRole->fresh()->name);

        Auth::login($this->makeSuperDev());
        $this->roleService()->save($this->roleForm(['id' => $devRole->id, 'name' => 'Platform Developer II', 'slug' => 'super-dev']));
        $this->assertSame('Platform Developer II', $devRole->fresh()->name);
    }

    public function test_service_non_privileged_actor_cannot_rename_an_ordinary_role_to_a_super_slug(): void
    {
        $agent = Role::create(['name' => 'Agent', 'slug' => 'agent']);
        Auth::login($this->makeUser());

        try {
            $this->roleService()->save($this->roleForm(['id' => $agent->id, 'name' => 'Agent', 'slug' => 'super-dev']));
            $this->fail('Expected AuthorizationException renaming to super-dev');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame('agent', $agent->fresh()->slug);
    }

    public function test_service_super_roles_cannot_be_deleted_by_anyone(): void
    {
        foreach (['super-admin', 'super-dev'] as $slug) {
            $role = Role::where('slug', $slug)->firstOrFail();

            foreach ([$this->makeUser(), $slug === 'super-dev' ? $this->makeSuperDev() : $this->makeSuperAdmin()] as $actor) {
                Auth::login($actor);
                try {
                    $this->roleService()->delete($role->id);
                    $this->fail("Expected DomainException deleting {$slug}");
                } catch (\DomainException) {
                    $this->addToAssertionCount(1);
                }
                $this->assertNotNull(Role::find($role->id));
            }
        }
    }

    public function test_service_ordinary_role_operations_are_unaffected(): void
    {
        Auth::login($this->makeUser());

        $id = $this->roleService()->save($this->roleForm(['name' => 'Agent', 'slug' => 'agent']));
        $this->roleService()->save($this->roleForm(['id' => $id, 'name' => 'Agent II', 'slug' => 'agent']));
        $this->assertSame('Agent II', Role::findOrFail($id)->name);
        $this->assertTrue($this->roleService()->delete($id));
        $this->assertNull(Role::find($id));
    }

    // ------------------------------------------------------------------
    // Service layer — Users (assign / modify super accounts)
    // ------------------------------------------------------------------

    public function test_service_non_privileged_actor_cannot_modify_super_accounts(): void
    {
        $devTarget = $this->makeSuperDev();
        $adminTarget = $this->makeSuperAdmin();
        Auth::login($this->makeUser());

        foreach ([$devTarget, $adminTarget] as $target) {
            try {
                $this->userService()->save($this->userForm(['id' => $target->id, 'name' => 'Pwned', 'email' => $target->email]));
                $this->fail('Expected AuthorizationException modifying a super account');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
            $this->assertNotSame('Pwned', $target->fresh()->name);
        }

        // Cross-super: a super-dev alone may not modify a super-admin account.
        Auth::login($devTarget);
        try {
            $this->userService()->save($this->userForm(['id' => $adminTarget->id, 'name' => 'Pwned', 'email' => $adminTarget->email]));
            $this->fail('Expected AuthorizationException for cross-super modify');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_service_holders_can_modify_their_own_super_accounts(): void
    {
        $devTarget = $this->makeSuperDev();
        Auth::login($this->makeSuperDev());
        $this->userService()->save($this->userForm(['id' => $devTarget->id, 'name' => 'Dev Renamed', 'email' => $devTarget->email]));
        $this->assertSame('Dev Renamed', $devTarget->fresh()->name);

        $adminTarget = $this->makeSuperAdmin();
        Auth::login($this->makeSuperAdmin());
        $this->userService()->save($this->userForm(['id' => $adminTarget->id, 'name' => 'Admin Renamed', 'email' => $adminTarget->email]));
        $this->assertSame('Admin Renamed', $adminTarget->fresh()->name);
    }

    public function test_service_assigning_a_super_role_requires_holding_it(): void
    {
        $devRole = Role::where('slug', 'super-dev')->firstOrFail();
        $adminRole = Role::where('slug', 'super-admin')->firstOrFail();

        // Non-super actor: rejected by the pre-existing subset rule.
        Auth::login($this->makeUser());
        try {
            $this->userService()->save($this->userForm(['password' => 'long-enough-1', 'roleIds' => [$devRole->id]]));
            $this->fail('Expected ValidationException assigning super-dev');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
        $this->assertDatabaseMissing('users', ['email' => 'someone@example.test']);

        // Cross-super: super-admin alone cannot mint a super-dev.
        Auth::login($this->makeSuperAdmin());
        try {
            $this->userService()->save($this->userForm(['password' => 'long-enough-1', 'roleIds' => [$devRole->id]]));
            $this->fail('Expected AuthorizationException for cross-super assignment');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
        $this->assertDatabaseMissing('users', ['email' => 'someone@example.test']);

        // Holders succeed.
        Auth::login($this->makeSuperDev());
        $devId = $this->userService()->save($this->userForm(['password' => 'long-enough-1', 'roleIds' => [$devRole->id]]));
        $this->assertSame(['super-dev'], User::findOrFail($devId)->roles()->pluck('slug')->all());

        Auth::login($this->makeSuperAdmin());
        $adminId = $this->userService()->save($this->userForm(['email' => 'admin2@example.test', 'password' => 'long-enough-1', 'roleIds' => [$adminRole->id]]));
        $this->assertSame(['super-admin'], User::findOrFail($adminId)->roles()->pluck('slug')->all());
    }

    public function test_service_ordinary_role_assignment_is_unaffected(): void
    {
        $agent = Role::create(['name' => 'Agent', 'slug' => 'agent']);
        $actor = $this->makeUser();
        $actor->roles()->attach($agent->id);
        Auth::login($actor->fresh());

        $id = $this->userService()->save($this->userForm(['password' => 'long-enough-1', 'roleIds' => [$agent->id]]));
        $this->assertSame(['agent'], User::findOrFail($id)->roles()->pluck('slug')->all());
    }

    // ------------------------------------------------------------------
    // Controller layer — Roles web + API
    // ------------------------------------------------------------------

    public function test_web_non_privileged_actor_cannot_create_or_edit_super_roles(): void
    {
        $manager = $this->makeUserWithPermissions(['roles.create', 'roles.edit', 'roles.delete']);
        $devRole = Role::where('slug', 'super-dev')->firstOrFail();
        $adminRole = Role::where('slug', 'super-admin')->firstOrFail();

        $this->actingAs($manager)->post('/admin/roles', ['name' => 'Clone', 'slug' => 'super-dev'])->assertForbidden();
        $this->assertSame(1, Role::where('slug', 'super-dev')->count());

        $this->actingAs($manager)->put("/admin/roles/{$devRole->id}", ['name' => 'Pwned', 'slug' => 'super-dev'])->assertForbidden();
        $this->assertNotSame('Pwned', $devRole->fresh()->name);

        $this->actingAs($manager)->put("/admin/roles/{$adminRole->id}", ['name' => 'Pwned', 'slug' => 'super-admin'])->assertForbidden();
        $this->assertNotSame('Pwned', $adminRole->fresh()->name);
    }

    public function test_web_holders_can_edit_their_super_roles_and_ordinary_ops_still_work(): void
    {
        $devRole = Role::where('slug', 'super-dev')->firstOrFail();
        $adminRole = Role::where('slug', 'super-admin')->firstOrFail();

        $this->actingAs($this->makeSuperDev())->put("/admin/roles/{$devRole->id}", [
            'name' => 'Platform Developer II', 'slug' => 'super-dev',
        ])->assertRedirect();
        $this->assertSame('Platform Developer II', $devRole->fresh()->name);

        $this->actingAs($this->makeSuperAdmin())->put("/admin/roles/{$adminRole->id}", [
            'name' => 'Super Administrator II', 'slug' => 'super-admin',
        ])->assertRedirect();
        $this->assertSame('Super Administrator II', $adminRole->fresh()->name);

        $manager = $this->makeUserWithPermissions(['roles.create', 'roles.edit']);
        $this->actingAs($manager)->post('/admin/roles', ['name' => 'Agent', 'slug' => 'agent'])->assertRedirect();
        $this->assertDatabaseHas('roles', ['slug' => 'agent']);
    }

    public function test_web_delete_of_a_super_role_is_refused_and_state_unchanged(): void
    {
        $devRole = Role::where('slug', 'super-dev')->firstOrFail();
        $manager = $this->makeUserWithPermissions(['roles.delete']);

        $this->withoutExceptionHandling();
        $this->expectException(\DomainException::class);
        try {
            $this->actingAs($manager)->delete("/admin/roles/{$devRole->id}");
        } finally {
            $this->assertNotNull(Role::find($devRole->id));
        }
    }

    public function test_api_non_privileged_actor_cannot_create_or_edit_super_roles(): void
    {
        $manager = $this->makeUserWithPermissions(['roles.create', 'roles.edit']);
        Sanctum::actingAs($manager);
        $devRole = Role::where('slug', 'super-dev')->firstOrFail();

        $this->postJson('/api/roles/save', ['name' => 'Clone', 'slug' => 'super-admin'])->assertForbidden();
        $this->assertSame(1, Role::where('slug', 'super-admin')->count());

        $this->postJson('/api/roles/save', ['id' => $devRole->id, 'name' => 'Pwned', 'slug' => 'super-dev'])->assertForbidden();
        $this->assertNotSame('Pwned', $devRole->fresh()->name);
    }

    // ------------------------------------------------------------------
    // Controller layer — Users web (assign / modify super accounts)
    // ------------------------------------------------------------------

    public function test_web_non_privileged_actor_cannot_modify_a_super_dev_account_or_grant_super_dev(): void
    {
        $devTarget = $this->makeSuperDev();
        $devRole = Role::where('slug', 'super-dev')->firstOrFail();
        $manager = $this->makeUserWithPermissions(['users.create', 'users.edit']);

        $this->actingAs($manager)->put("/admin/users/{$devTarget->id}", [
            'name' => 'Pwned', 'email' => $devTarget->email,
        ])->assertForbidden();
        $this->assertNotSame('Pwned', $devTarget->fresh()->name);

        // A super-admin who is not a super-dev cannot grant super-dev.
        $this->actingAs($this->makeSuperAdmin())->post('/admin/users', [
            'name' => 'Minted', 'email' => 'minted@example.test', 'password' => 'long-enough-1',
            'roleIds' => [$devRole->id],
        ])->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'minted@example.test']);

        // The super-dev holder can grant it.
        $this->actingAs($this->makeSuperDev())->post('/admin/users', [
            'name' => 'Minted', 'email' => 'minted@example.test', 'password' => 'long-enough-1',
            'roleIds' => [$devRole->id],
        ])->assertRedirect();
        $this->assertSame(['super-dev'], User::where('email', 'minted@example.test')->firstOrFail()->roles()->pluck('slug')->all());
    }
}
