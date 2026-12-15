<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Feature\Core;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\File;
use LaraSlice\Commands\SliceLifecycleCommand;
use LaraSlice\Core\Lifecycle\SliceLifecycleMachine;
use LaraSlice\Core\Lifecycle\SliceLifecycleRegistry;
use LaraSlice\Support\InstalledSliceNav;
use LaraSlice\Support\NavStructure;
use LaraSlice\Tests\TestCase;
use RuntimeException;

final class InstalledSliceLifecycleCoreTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/ls-lifecycle-core-'.uniqid();
        mkdir($this->root, 0777, true);
        config([
            'laraslice.lifecycle.enabled' => true,
            'laraslice.lifecycle.routes_enabled' => true,
            'laraslice.lifecycle.layout' => 'layouts.app',
            'laraslice.lifecycle.lock_path' => $this->root.'/slices.lock.json',
            'laraslice.lifecycle.slices_path' => $this->root.'/slices',
            'laraslice.lifecycle.ledger_path' => $this->root.'/.lifecycle/ledger',
            'laraslice.nav.installed_group' => true,
            'laraslice.nav.installed_group_label' => 'Installed Slices',
        ]);
        $this->app->forgetInstance(SliceLifecycleRegistry::class);
        $this->app->singleton(SliceLifecycleRegistry::class, fn () => new SliceLifecycleRegistry());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function fakePrincipal(string $role): Authenticatable
    {
        $user = new class extends Authenticatable {};
        $user->id = 1;
        $user->role = $role;

        return $user;
    }

    public function test_install_transaction_writes_ledger_and_only_active_contributes_to_nav(): void
    {
        $registry = app(SliceLifecycleRegistry::class);
        [$meta, $decl, $fixtures] = SliceLifecycleCommand::attendancePlusFixture();
        $result = $registry->install($meta, $decl, $fixtures);

        $this->assertSame(SliceLifecycleMachine::STATE_ACTIVE, $result['record']['state']);
        $this->assertSame('committed', $result['ledger']['outcome']);
        $this->assertSame(
            ['plan', 'stage-files', 'swap-files', 'verify', 'activate'],
            array_column($result['ledger']['steps'], 'step')
        );

        $admin = $this->fakePrincipal('super_admin');
        $items = InstalledSliceNav::items($admin);
        $this->assertCount(1, $items);
        $this->assertSame('Attendance Plus', $items[0]['label']);
        $this->assertStringEndsWith('/installed-slices/attendance-plus', $items[0]['url']);

        // Non-active states must NEVER contribute to nav
        foreach (['planned', 'applying', 'verified', 'disabled', 'failed', 'uninstalling'] as $nonActive) {
            $lock = $registry->loadLock();
            $lock['installed']['acme/attendance-plus']['state'] = $nonActive;
            file_put_contents($registry->lockPath(), json_encode($lock));
            $this->assertSame([], InstalledSliceNav::items($admin), "State '{$nonActive}' leaked into nav!");
        }
    }

    public function test_config_toggles_disable_nav_contribution(): void
    {
        $registry = app(SliceLifecycleRegistry::class);
        [$meta, $decl, $fixtures] = SliceLifecycleCommand::attendancePlusFixture();
        $registry->install($meta, $decl, $fixtures);

        $admin = $this->fakePrincipal('super_admin');
        $this->assertCount(1, InstalledSliceNav::items($admin));

        config(['laraslice.nav.installed_group' => false]);
        $this->assertSame([], InstalledSliceNav::items($admin));
        $this->assertNull(InstalledSliceNav::group($admin));

        config(['laraslice.nav.installed_group' => true, 'laraslice.lifecycle.enabled' => false]);
        $this->assertSame([], InstalledSliceNav::items($admin));
        $this->assertSame([], $registry->activeSlices());
    }

    public function test_fault_injection_before_activate_rolls_back_and_stays_non_live(): void
    {
        $registry = app(SliceLifecycleRegistry::class);
        [$meta, $decl, $fixtures] = SliceLifecycleCommand::attendancePlusFixture();

        try {
            $registry->install($meta, $decl, $fixtures, static function (string $step): void {
                if ($step === 'verify') {
                    throw new RuntimeException('Simulated verify crash');
                }
            });
            $this->fail('Expected exception during verify');
        } catch (RuntimeException $e) {
            $this->assertSame('Simulated verify crash', $e->getMessage());
        }

        $this->assertSame([], $registry->activeSlices());
        $this->assertSame('removed', $registry->state('acme/attendance-plus'));
        $this->assertDirectoryDoesNotExist($this->root.'/slices/attendance-plus');
    }

    public function test_code_package_lands_disabled_quarantined_and_cannot_enable(): void
    {
        $registry = app(SliceLifecycleRegistry::class);
        $res = $registry->install([
            'name' => 'acme/code-plugin',
            'version' => '1.0.0',
            'kind' => 'code',
            'capabilities' => ['ui:panel', 'code:execute'],
        ]);

        $this->assertSame(SliceLifecycleMachine::STATE_DISABLED, $res['record']['state']);
        $this->assertTrue($res['record']['quarantine']);
        $this->assertSame([], $registry->activeSlices());

        $this->expectException(\DomainException::class);
        $registry->enable('acme/code-plugin');
    }

    public function test_uninstall_transitions_through_uninstalling_to_removed_and_clears_nav(): void
    {
        $registry = app(SliceLifecycleRegistry::class);
        [$meta, $decl, $fixtures] = SliceLifecycleCommand::attendancePlusFixture();
        $registry->install($meta, $decl, $fixtures);

        $res = $registry->uninstall('acme/attendance-plus');
        $this->assertSame(SliceLifecycleMachine::STATE_REMOVED, $res['state']);
        $this->assertSame('removed', $registry->state('acme/attendance-plus'));
        $this->assertSame([], $registry->activeSlices());
        $this->assertDirectoryDoesNotExist($this->root.'/slices/attendance-plus');

        $steps = $res['ledger']['steps'];
        $this->assertSame(['active', 'planned', 'uninstalling'], array_column($steps, 'state_before'));
        $this->assertSame(['planned', 'uninstalling', 'removed'], array_column($steps, 'state_after'));
    }

    public function test_rbac_gates_view_and_uninstall_in_core(): void
    {
        $staff = $this->fakePrincipal('staff');
        $inspector = $this->fakePrincipal('inspector');
        $schoolAdmin = $this->fakePrincipal('school_admin');
        $superAdmin = $this->fakePrincipal('super_admin');
        $principal = $this->fakePrincipal('principal');

        $this->assertFalse(InstalledSliceNav::canView($staff));
        $this->assertFalse(InstalledSliceNav::canUninstall($staff));

        $this->assertTrue(InstalledSliceNav::canView($inspector));
        $this->assertFalse(InstalledSliceNav::canUninstall($inspector));

        $this->assertTrue(InstalledSliceNav::canView($principal));
        $this->assertFalse(InstalledSliceNav::canUninstall($principal));

        $this->assertTrue(InstalledSliceNav::canView($schoolAdmin));
        $this->assertTrue(InstalledSliceNav::canUninstall($schoolAdmin));

        $this->assertTrue(InstalledSliceNav::canView($superAdmin));
        $this->assertTrue(InstalledSliceNav::canUninstall($superAdmin));

        // Session Inspector Mode renders even super_admin read-only
        session(['inspector_mode' => true]);
        $this->assertTrue(InstalledSliceNav::canView($superAdmin));
        $this->assertFalse(InstalledSliceNav::canUninstall($superAdmin));
        session()->forget('inspector_mode');
    }

    public function test_core_http_routes_render_real_view_and_enforce_rbac(): void
    {
        $registry = app(SliceLifecycleRegistry::class);
        [$meta, $decl, $fixtures] = SliceLifecycleCommand::attendancePlusFixture();
        $registry->install($meta, $decl, $fixtures);

        $admin = $this->makeSuperAdmin();
        $this->actingAs($admin)
            ->get('/installed-slices/attendance-plus')
            ->assertOk()
            ->assertSee('Attendance Plus')
            ->assertSee('Attendance Records')
            ->assertSee('attendance_date')
            ->assertSee('Uninstall');

        $staff = $this->makeUser(['email' => 'staff-core@example.test']);
        $staff->role = 'staff';
        $this->actingAs($staff)->get('/installed-slices/attendance-plus')->assertForbidden();
        $this->actingAs($staff)->post('/installed-slices/attendance-plus/uninstall')->assertForbidden();
        $this->assertSame('active', $registry->state('acme/attendance-plus'));

        $this->actingAs($admin)->post('/installed-slices/attendance-plus/uninstall')->assertRedirect();
        $this->assertSame('removed', $registry->state('acme/attendance-plus'));
        $this->actingAs($admin)->get('/installed-slices/attendance-plus')->assertNotFound();
    }

    public function test_mobile_nav_structure_keeps_installed_slices_in_overflow_never_bottom_bar(): void
    {
        $registry = app(SliceLifecycleRegistry::class);
        [$meta, $decl, $fixtures] = SliceLifecycleCommand::attendancePlusFixture();
        $registry->install($meta, $decl, $fixtures);

        $admin = $this->fakePrincipal('super_admin');
        $navMain = InstalledSliceNav::mobileNavStructure([
            ['title' => 'Overview', 'url' => '/overview'],
            ['title' => 'Staff', 'url' => '/staff'],
        ], $admin, $registry, ['title' => 'More', 'url' => '/more']);

        $mobile = NavStructure::mobileNav($navMain, 4);
        $primaryTitles = array_column($mobile['primary'], 'title');
        $this->assertSame(['Overview', 'Staff', 'More'], $primaryTitles);
        $this->assertNotContains('Attendance Plus', $primaryTitles);

        $overflowTitles = [];
        foreach ($mobile['overflow'] as $grp) {
            foreach ($grp['items'] as $it) {
                $overflowTitles[] = $it['title'];
            }
        }
        $this->assertContains('Attendance Plus', $overflowTitles);
    }
}
