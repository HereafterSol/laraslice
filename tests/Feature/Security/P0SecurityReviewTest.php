<?php

namespace LaraSlice\Tests\Feature\Security;

use Illuminate\Support\Facades\DB;
use LaraSlice\Core\Audit\AuditChain;
use LaraSlice\Core\Audit\AuditLogger;
use LaraSlice\Core\Tenancy\TenantManager;
use LaraSlice\Slices\Roles\Models\Role;
use LaraSlice\Slices\Users\Models\User;
use LaraSlice\Tests\TestCase;

/**
 * P0 security review 12 Dec 2026 regression probes. Each test failed
 * (exploit succeeded) on the pre-fix code.
 */
class P0SecurityReviewTest extends TestCase
{
    private function makeWithRole(string $slug): User
    {
        $user = $this->makeUser();
        $role = Role::firstOrCreate(['slug' => $slug], ['name' => $slug]);
        $user->roles()->attach($role->id);

        return $user->fresh();
    }

    public function test_super_dev_cannot_issue_device_code_or_reset_super_admin_mfa(): void
    {
        $admin = $this->makeWithRole('super-admin');
        $dev = $this->makeWithRole('super-dev');

        $this->actingAs($dev)->withSession(['mfa_verified_at' => now()->timestamp])
            ->post("/admin/users/mfa/{$admin->id}/issue-device-code")->assertForbidden();
        $this->actingAs($dev)->withSession(['mfa_verified_at' => now()->timestamp])
            ->post("/admin/users/mfa/{$admin->id}/reset-enrollment")->assertForbidden();
        $this->assertSame(0, DB::table('user_connect')->where('user_id', $admin->id)->count());
    }

    public function test_device_code_is_long_and_never_logged_in_plaintext(): void
    {
        $admin = $this->makeWithRole('super-admin');
        $target = $this->makeUser();

        $response = $this->actingAs($admin)->withSession(['mfa_verified_at' => now()->timestamp])
            ->post("/admin/users/mfa/{$target->id}/issue-device-code");
        $response->assertRedirect();
        $code = session('device_code_modal')['code'] ?? null;
        $this->assertNotNull($code);
        $this->assertMatchesRegularExpression('/^DEV-[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{10}$/', $code);
        $logs = DB::table('user_security_logs')->pluck('payload')->implode(' ')
            .DB::table('user_security_logs')->pluck('event_type')->implode(' ');
        $this->assertStringNotContainsString($code, $logs);
    }

    public function test_passkey_options_do_not_leak_credential_ids_by_email(): void
    {
        $admin = $this->makeWithRole('super-admin');
        DB::table('user_passkeys')->insert([
            'user_id' => $admin->id, 'credential_id' => 'secret-cred-id-123',
            'public_key' => 'pk', 'sign_count' => 0, 'label' => 'x',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $options = $this->getJson('/login/passkey/options?email='.urlencode($admin->email))
            ->assertOk()->json();
        $this->assertSame([], $options['args']['publicKey']['allowCredentials'] ?? []);
        $this->assertStringNotContainsString('secret-cred-id-123', json_encode($options));
    }

    public function test_audit_chain_binds_slice_and_metadata_and_rejects_null_hash(): void
    {
        AuditLogger::record(['slice' => 'certifusion', 'action' => 'record.verified',
            'actor_id' => 7, 'scope' => '3', 'metadata' => ['record_id' => 9],
            'new_values' => ['record_id' => 9]]);
        $this->assertTrue(AuditChain::verify()['ok']);

        // Tampering with slice (hiding the entry) breaks the v2 chain.
        DB::table(AuditLogger::TABLE_NAME)->update(['slice' => 'hidden']);
        $this->assertFalse(AuditChain::verify()['ok']);
        DB::table(AuditLogger::TABLE_NAME)->update(['slice' => 'certifusion']);
        $this->assertTrue(AuditChain::verify()['ok']);

        // Nulling the hash is tampering, not a skippable row.
        DB::table(AuditLogger::TABLE_NAME)->update(['entry_hash' => null]);
        $this->assertFalse(AuditChain::verify()['ok']);
    }

    public function test_legacy_prune_refuses_chained_entries(): void
    {
        AuditLogger::record(['slice' => 'x', 'action' => 'y']);
        DB::table(AuditLogger::TABLE_NAME)->update(['created_at' => now()->subDays(400)]);

        $this->artisan('laraslice:audit:prune', ['--days' => 30, '--force' => true])
            ->assertFailed();
        $this->assertSame(1, DB::table(AuditLogger::TABLE_NAME)->count());
    }

    public function test_tenant_header_claim_requires_membership(): void
    {
        config(['laraslice.tenancy.enabled' => true, 'laraslice.tenancy.tenant_key' => 'tenant_id']);
        $user = $this->makeUser();
        $user->tenant_id = 1;

        // Anonymous header claim establishes nothing.
        request()->headers->set('X-Tenant-Id', '2');
        $this->assertNull(TenantManager::getCurrentTenantId());

        // Non-member authenticated claim is ignored; own tenant resolves.
        $this->actingAs($user);
        $this->assertSame(1, TenantManager::getCurrentTenantId());

        // Super-dev may not act in a tenant under the platform scope.
        $dev = $this->makeWithRole('super-dev');
        $this->assertFalse(TenantManager::userMayActInTenant($dev, 2));
        config(['laraslice.access.super_dev_scope' => 'all']);
        $this->assertTrue(TenantManager::userMayActInTenant($dev, 2));
    }
}
