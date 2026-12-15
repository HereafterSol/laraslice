<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Feature\Core;

use LaraSlice\Core\Tenancy\TenantManager;
use LaraSlice\Core\Tenancy\Traits\HasTenant;
use LaraSlice\Slices\ApiTokens\Models\ApiPersonalAccessToken;
use LaraSlice\Slices\Party\Models\Party;
use LaraSlice\Slices\Party\Models\PartyMembership;
use LaraSlice\Slices\Party\Models\PartyPrincipal;
use LaraSlice\Slices\Roles\Models\Permission;
use LaraSlice\Slices\Roles\Models\Role;
use LaraSlice\Slices\Settings\Models\Setting;
use LaraSlice\Slices\Users\Models\User;
use LaraSlice\Slices\Users\Models\UserAttempt;
use LaraSlice\Slices\Users\Models\UserCheck;
use LaraSlice\Slices\Users\Models\UserCode;
use LaraSlice\Slices\Users\Models\UserConnect;
use LaraSlice\Slices\Users\Models\UserCred;
use LaraSlice\Slices\Users\Models\UserDetail;
use LaraSlice\Slices\Users\Models\UserDevice;
use LaraSlice\Slices\Users\Models\UserFactor;
use LaraSlice\Slices\Users\Models\UserPasskey;
use LaraSlice\Slices\Users\Models\UserPushDevice;
use LaraSlice\Slices\Users\Models\UserRecoveryCode;
use LaraSlice\Slices\Users\Models\UserReset;
use LaraSlice\Slices\Users\Models\UserSecurityLog;
use LaraSlice\Slices\Users\Models\UserToken;
use LaraSlice\Slices\Workflows\Models\Workflow;
use LaraSlice\Slices\Workflows\Models\WorkflowLog;
use LaraSlice\Slices\Workflows\Models\WorkflowRoutingRule;
use LaraSlice\Slices\Workflows\Models\WorkflowState;
use LaraSlice\Slices\Workflows\Models\WorkflowTransition;
use LaraSlice\Tests\TestCase;

/**
 * D4 (Claude final review, 9 Dec 2026): core models holding
 * tenant-owned operational data carry HasTenant as a true no-op
 * while tenancy is disabled; with tenancy on, their tables (which
 * carry no tenant key column) fail closed instead of leaking
 * unscoped rows.
 *
 * The identity roots are a DECLARED exemption, pinned here: Users
 * + satellites, Party, Roles and the Sanctum token model are
 * platform-global (identity is a supplier, not an isolation
 * boundary — and the token lookup proved it: scoping
 * ApiPersonalAccessToken makes every authenticated request 401
 * once tenancy is enabled, because authentication precedes tenant
 * resolution).
 */
class TenancyCoreModelsTest extends TestCase
{
    /** Core models that hold tenant-owned operational data. */
    private const SCOPED = [
        Setting::class,
        Workflow::class,
        WorkflowLog::class,
        WorkflowRoutingRule::class,
        WorkflowState::class,
        WorkflowTransition::class,
    ];

    /** Identity roots: platform-global by design (declared exemption). */
    private const EXEMPT_IDENTITY = [
        ApiPersonalAccessToken::class,
        Party::class,
        PartyMembership::class,
        PartyPrincipal::class,
        Permission::class,
        Role::class,
        User::class,
        UserAttempt::class,
        UserCheck::class,
        UserCode::class,
        UserConnect::class,
        UserCred::class,
        UserDetail::class,
        UserDevice::class,
        UserFactor::class,
        UserPasskey::class,
        UserPushDevice::class,
        UserRecoveryCode::class,
        UserReset::class,
        UserSecurityLog::class,
        UserToken::class,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        TenantManager::setTenant(null);
        TenantManager::disable();
    }

    protected function tearDown(): void
    {
        TenantManager::setTenant(null);
        TenantManager::disable();
        parent::tearDown();
    }

    public function test_scoped_and_exempt_census_is_pinned(): void
    {
        foreach (self::SCOPED as $model) {
            $this->assertContains(
                HasTenant::class,
                class_uses_recursive($model),
                "{$model} holds tenant-owned data and must carry HasTenant (D4)"
            );
        }
        foreach (self::EXEMPT_IDENTITY as $model) {
            $this->assertNotContains(
                HasTenant::class,
                class_uses_recursive($model),
                "{$model} is an identity root — platform-global by declared exemption (D4)"
            );
        }
        $this->assertCount(6, self::SCOPED);
        $this->assertCount(21, self::EXEMPT_IDENTITY);
    }

    public function test_scoped_models_behave_normally_with_tenancy_disabled(): void
    {
        Setting::create(['key' => 'd4.probe', 'value' => 'on']);
        $workflow = Workflow::create(['name' => 'D4 Probe Flow', 'slug' => 'd4-probe-flow']);

        $this->assertSame(1, Setting::where('key', 'd4.probe')->count());
        $this->assertSame(1, Workflow::where('name', 'D4 Probe Flow')->count());
        // No tenant attribute was stamped while tenancy is off.
        $this->assertArrayNotHasKey('company_id', $workflow->getAttributes());
    }

    public function test_enabling_tenancy_fails_closed_for_scoped_models_only(): void
    {
        Setting::create(['key' => 'd4.probe', 'value' => 'on']);
        Workflow::create(['name' => 'D4 Probe Flow', 'slug' => 'd4-probe-flow']);
        User::create([
            'name' => 'D4 Probe',
            'email' => 'd4-probe@example.com',
            'password' => 'probe-password-1',
        ]);
        $usersBefore = User::count();

        TenantManager::enable();
        TenantManager::setTenant(1);
        // Scoped models: no exception, no unscoped rows — the
        // empty set, audited as scope.missing_column.
        $this->assertSame(0, Setting::count());
        $this->assertSame(0, Workflow::count());
        // Identity root: still resolvable, so authentication can
        // establish who the principal is (and then their tenant).
        $this->assertSame($usersBefore, User::count());

        TenantManager::disable();
        $this->assertSame(1, Setting::where('key', 'd4.probe')->count());
        $this->assertSame(1, Workflow::where('name', 'D4 Probe Flow')->count());
    }
}
