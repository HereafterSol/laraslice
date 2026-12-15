<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Feature\Core;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use LaraSlice\Core\Security\Access;
use LaraSlice\Core\Security\PermissionOverrides;
use LaraSlice\Tests\TestCase;

/**
 * Provider-hang regression (12 Dec 2026, Certifusion fresh app):
 * a host user model that does NOT use HasSlicePermissions still
 * has can() (every Laravel Authenticatable does, via Authorizable).
 * The provider's Gate::before called Access::allows(), whose
 * host fallback called $user->can(), which re-entered Gate::before
 * — unbounded recursion (the request hung) on the first ability
 * check, e.g. the navigation view composer calling
 * $currentUser->can($requiredPermission) on every page render.
 * The package therefore had to stay dont-discover in that app.
 *
 * The fix must terminate AND preserve semantics: host Gate
 * definitions still decide abilities LaraSlice does not grant,
 * while a per-person revoke (deny precedence, G3) binds at the
 * Gate layer too — not only inside Access::allows().
 */
class AccessGateRecursionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('user_permissions')) {
            Schema::create('user_permissions', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id');
                $t->string('permission');
                $t->string('effect');
                $t->unsignedBigInteger('granted_by')->nullable();
                $t->string('note')->nullable();
                $t->timestamps();
            });
        }
        PermissionOverrides::forgetMemo();
        config(['laraslice.access.step_up_abilities' => []]);
    }

    /**
     * A plain host-app user: Authenticatable (so can() exists),
     * no HasSlicePermissions trait (no hasPermission/hasRole).
     */
    private function hostUser(int $id): Authenticatable
    {
        $user = new class extends Authenticatable
        {
            protected $guarded = [];

            public $timestamps = false;
        };
        $user->forceFill(['id' => $id, 'name' => 'Host User', 'email' => "host{$id}@example.test"]);

        return $user;
    }

    public function test_gate_check_for_host_user_without_slice_trait_terminates_and_denies(): void
    {
        $user = $this->hostUser(101);

        // Each of these hung (unbounded Gate::before <-> Access
        // <-> $user->can() recursion) before the fix.
        $this->assertFalse($user->can('projects.view'));
        $this->assertFalse(Gate::forUser($user)->allows('projects.view'));
        $this->assertFalse(Access::allows($user, 'projects.view'));
        $this->assertFalse(Access::allows($user, ['projects.view', 'projects.delete']));
    }

    public function test_host_gate_definition_still_decides_for_host_user(): void
    {
        Gate::define('host.only', fn ($user) => (int) $user->id === 102);
        $allowed = $this->hostUser(102);
        $denied = $this->hostUser(103);

        // Direct Access check keeps the documented host fallback…
        $this->assertTrue(Access::allows($allowed, 'host.only'));
        $this->assertFalse(Access::allows($denied, 'host.only'));
        // …and the Gate path reaches the same definition.
        $this->assertTrue($allowed->can('host.only'));
        $this->assertFalse($denied->can('host.only'));
    }

    public function test_host_definition_may_check_a_different_ability(): void
    {
        Gate::define('host.leaf', fn ($user) => true);
        Gate::define('host.parent', fn ($user) => $user->can('host.leaf'));

        $user = $this->hostUser(104);

        // The re-entrancy guard is per ability, not global: a
        // definition consulting another ability still evaluates.
        $this->assertTrue($user->can('host.parent'));
        $this->assertTrue(Access::allows($user, 'host.parent'));
    }

    public function test_revoke_override_binds_at_the_gate_layer_for_host_user(): void
    {
        Gate::define('host.revocable', fn ($user) => true);
        $user = $this->hostUser(105);
        $this->assertTrue($user->can('host.revocable'));

        PermissionOverrides::set(105, 'host.revocable', 'revoke');

        // Deny precedence (G3) must hold through Gate::before too:
        // returning null there would let the host definition allow
        // an ability Access::allows() denies.
        $this->assertFalse(Access::allows($user, 'host.revocable'));
        $this->assertFalse($user->can('host.revocable'));
    }

    public function test_revoke_and_step_up_bind_at_the_gate_layer_for_slice_user(): void
    {
        $admin = $this->makeSuperAdmin();

        PermissionOverrides::set((int) $admin->id, 'users.delete', 'revoke');
        // HasSlicePermissions::hasPermission() is unconditionally
        // true for super roles; the Gate bridge must not use it to
        // bypass the revoke (or a missing step-up) Access enforces.
        $this->assertFalse(Access::allows($admin, 'users.delete'));
        $this->assertFalse($admin->can('users.delete'));
        $this->assertTrue($admin->can('users.view'));

        config(['laraslice.access.step_up_abilities' => ['users.impersonate']]);
        $this->assertFalse($admin->can('users.impersonate'));
        Access::markStepUp();
        $this->assertTrue($admin->can('users.impersonate'));
    }
}
