<?php

namespace LaraSlice\Tests\Feature\Slices;

use Illuminate\Support\Facades\DB;
use LaraSlice\Slices\Roles\Models\Role;
use LaraSlice\Tests\TestCase;

/**
 * Roles — GitHub-pattern web surface (UI rebuild S6):
 * searchable table with member/permission summaries and a
 * clone action that copies the permission set.
 */
class RolesWebTest extends TestCase
{
    public function test_index_table_search_and_summaries(): void
    {
        $admin = $this->makeUserWithPermissions(['roles.view']);
        Role::create(['name' => 'Support Lead', 'slug' => 'support-lead', 'description' => 'Front line']);
        Role::create(['name' => 'Warehouse', 'slug' => 'warehouse']);

        $this->actingAs($admin)->get('/admin/roles')->assertOk()
            ->assertSee('Support Lead')->assertSee('Warehouse')->assertSee('Permissions');
        $this->actingAs($admin)->get('/admin/roles?q=support')->assertOk()
            ->assertSee('Support Lead')->assertDontSee('Warehouse');
    }

    public function test_clone_copies_permissions_and_audits(): void
    {
        $admin = $this->makeUserWithPermissions(['roles.view', 'roles.create']);
        $role = Role::create(['name' => 'Agent', 'slug' => 'agent']);
        $permId = DB::table('permissions')->where('slug', 'roles.view')->value('id');
        if ($permId === null) {
            $permId = DB::table('permissions')->insertGetId(['name' => 'roles.view', 'slug' => 'roles.view', 'group' => 'roles', 'created_at' => now(), 'updated_at' => now()]);
        }
        $role->permissions()->sync([$permId]);

        $this->actingAs($admin)->post('/admin/roles/'.$role->id.'/clone')->assertRedirect('/admin/roles');
        $copy = Role::where('name', 'Agent copy')->first();
        $this->assertNotNull($copy);
        $this->assertSame([$permId], $copy->permissions->pluck('id')->all());
        $this->assertTrue(DB::table('laraslice_audit_logs')->where('action', 'roles.role_cloned')->where('entity_id', $copy->id)->exists());
    }
}
