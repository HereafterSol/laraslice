<?php

namespace LaraSlice\Tests\Feature\Slices;

use Illuminate\Support\Facades\DB;
use LaraSlice\Core\Audit\AuditLogger;
use LaraSlice\Tests\TestCase;

/**
 * Audit slice — admin web UI (UI rebuild S1). The sidebar must
 * land on a human surface, never the raw JSON API.
 */
class AuditWebTest extends TestCase
{
    public function test_web_index_requires_login_and_permission(): void
    {
        $this->get('/audit')->assertRedirect();
        $plain = $this->makeUser();
        $this->actingAs($plain)->get('/audit')->assertForbidden();
    }

    public function test_web_index_renders_humanised_entries(): void
    {
        AuditLogger::record(['slice' => 'party', 'action' => 'party.created', 'actor' => 'principal:42', 'entity_type' => 'party', 'entity_id' => 1]);
        $reader = $this->makeUserWithPermissions(['audit.view']);
        $response = $this->actingAs($reader)->get('/audit');
        $response->assertOk();
        $response->assertSee('Audit Log');
        $response->assertSee('Party created');
        $response->assertDontSee('principal:42');
        $response->assertDontSee('party.created');
    }

    public function test_web_show_renders_diff_and_integrity(): void
    {
        AuditLogger::record(['slice' => 'users', 'action' => 'user.updated', 'actor' => 'principal:42', 'entity_type' => 'user', 'entity_id' => 3, 'old_values' => ['name' => 'Old'], 'new_values' => ['name' => 'New']]);
        $id = (int) DB::table('laraslice_audit_logs')->max('id');
        $reader = $this->makeUserWithPermissions(['audit.view']);
        $response = $this->actingAs($reader)->get('/audit/'.$id);
        $response->assertOk();
        $response->assertSee('What changed');
        $response->assertSee('Integrity');
    }

    public function test_web_export_streams_csv(): void
    {
        AuditLogger::record(['slice' => 'x', 'action' => 'x.exported', 'actor' => 'principal:1']);
        $reader = $this->makeUserWithPermissions(['audit.view']);
        $response = $this->actingAs($reader)->get('/audit/export');
        $response->assertOk();
        $this->assertStringStartsWith('text/csv', (string) $response->headers->get('content-type'));
    }
}
