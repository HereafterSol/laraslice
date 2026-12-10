<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Feature\Core;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LaraSlice\Core\Security\Access;
use LaraSlice\Core\Security\PermissionOverrides;
use LaraSlice\Tests\TestCase;

/**
 * G3 regression (9 Dec 2026): Access used to short-circuit for
 * super personas — an unconditional bypass contradicting C1 rule
 * 6 / C7 rule 6 ("a privileged principal is a scoped policy, never
 * a bypass"). The platform grant is now evaluated inside the same
 * pipeline: revokes bind it, sensitive abilities need a step-up,
 * and ordinary grants are untouched.
 */
class AccessPlatformGrantTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['user_permissions', 'permission_role', 'role_user', 'permissions', 'roles'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
        });
        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
        });
        Schema::create('role_user', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id');
            $t->unsignedBigInteger('user_id');
        });
        Schema::create('permission_role', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('role_id');
        });
        Schema::create('user_permissions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('permission');
            $t->string('effect');
            $t->unsignedBigInteger('granted_by')->nullable();
            $t->string('note')->nullable();
            $t->timestamps();
        });
        PermissionOverrides::forgetMemo();
        config(['laraslice.access.step_up_abilities' => []]);
    }

    private function user(int $id, array $roles = [], array $permissions = []): object
    {
        return new class($id, $roles, $permissions)
        {
            public function __construct(public int $id, public array $roles, public array $permissions) {}

            public function hasRole(string $slug): bool
            {
                return in_array($slug, $this->roles, true);
            }

            public function hasPermission(string $ability): bool
            {
                return in_array($ability, $this->permissions, true);
            }
        };
    }

    public function test_platform_grant_allows_super_admin(): void
    {
        $admin = $this->user(1, ['super-admin']);
        $this->assertTrue(Access::allows($admin, 'anything.at.all'));
        $this->assertSame('all', Access::scopeFor($admin, 'anything.at.all'));
    }

    public function test_revoke_override_binds_the_platform_grant(): void
    {
        $admin = $this->user(2, ['super-admin']);
        PermissionOverrides::set(2, 'users.delete', 'revoke');
        // The G3 regression: this used to be true (bypass).
        $this->assertFalse(Access::allows($admin, 'users.delete'));
        $this->assertSame('none', Access::scopeFor($admin, 'users.delete'));
        // …while other abilities still flow from the platform grant.
        $this->assertTrue(Access::allows($admin, 'users.view'));
    }

    public function test_override_grant_still_allows_an_ordinary_user(): void
    {
        $user = $this->user(3);
        PermissionOverrides::set(3, 'reports.export', 'grant');
        $this->assertTrue(Access::allows($user, 'reports.export'));
        $this->assertFalse(Access::allows($user, 'reports.delete'));
    }

    public function test_step_up_required_for_declared_sensitive_abilities(): void
    {
        config(['laraslice.access.step_up_abilities' => ['users.impersonate']]);
        $admin = $this->user(4, ['super-admin']);

        // No step-up recorded: the platform grant does not allow it.
        $this->assertFalse(Access::allows($admin, 'users.impersonate'));
        // Non-sensitive abilities are unaffected.
        $this->assertTrue(Access::allows($admin, 'users.view'));

        Access::markStepUp();
        $this->assertTrue(Access::allows($admin, 'users.impersonate'));
    }

    public function test_step_up_does_not_create_grants_for_ordinary_users(): void
    {
        config(['laraslice.access.step_up_abilities' => ['users.impersonate']]);
        $user = $this->user(5);
        Access::markStepUp();
        $this->assertFalse(Access::allows($user, 'users.impersonate'));
    }

    public function test_role_permission_path_is_unchanged(): void
    {
        $user = $this->user(6, [], ['projects.view']);
        $this->assertTrue(Access::allows($user, 'projects.view'));
        $this->assertFalse(Access::allows($user, 'projects.delete'));
    }
}
