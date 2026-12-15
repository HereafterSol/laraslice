<?php

namespace LaraSlice\Tests\Feature\Core;

use LaraSlice\Tests\TestCase;

/**
 * Core Workflows route gate: declared workflows.* permissions enforced
 * upstream (previously auth-only — every signed-in user could open and
 * mutate workflow definitions).
 */
class WorkflowsRouteGateTest extends TestCase
{
    public function test_user_without_workflows_permission_is_forbidden_everywhere(): void
    {
        $nobody = $this->makeUser();

        $this->actingAs($nobody)->get('/admin/workflows')->assertForbidden();
        $this->actingAs($nobody)->get('/admin/workflows/inbox')->assertForbidden();
        $this->actingAs($nobody)->get('/admin/workflows/logs')->assertForbidden();
        $this->actingAs($nobody)->post('/admin/workflows', ['name' => 'X', 'slug' => 'x'])->assertForbidden();
        $this->actingAs($nobody)->post('/admin/workflows/seed-examples')->assertForbidden();
        $this->actingAs($nobody)->post('/admin/workflows/transition/users/1', ['transition' => 'approve'])->assertForbidden();
        $this->actingAs($nobody)->post('/admin/workflows/bulk-transition/users', [])->assertForbidden();
    }

    public function test_view_permission_reads_but_cannot_manage_or_transition(): void
    {
        $viewer = $this->makeUserWithPermissions(['workflows.view']);

        $this->actingAs($viewer)->get('/admin/workflows')->assertOk();
        $this->actingAs($viewer)->post('/admin/workflows', ['name' => 'X', 'slug' => 'x'])->assertForbidden();
        $this->actingAs($viewer)->post('/admin/workflows/transition/users/1', ['transition' => 'approve'])->assertForbidden();
    }

    public function test_manage_permission_can_create_but_not_transition(): void
    {
        $manager = $this->makeUserWithPermissions(['workflows.manage']);

        $this->actingAs($manager)->post('/admin/workflows', ['name' => 'Gate Probe', 'slug' => 'gate-probe'])
            ->assertRedirect();
        $this->assertDatabaseHas('laraslice_workflows', ['slug' => 'gate-probe']);
        $this->actingAs($manager)->post('/admin/workflows/transition/users/1', ['transition' => 'approve'])->assertForbidden();
    }

    public function test_super_admin_passes_the_gate(): void
    {
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin)->get('/admin/workflows')->assertOk();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin/workflows')->assertRedirect();
    }
}
